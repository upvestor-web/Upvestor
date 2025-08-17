<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Http\Controllers\FrontEnd\MiscellaneousController;
use App\Http\Controllers\Vendor\VendorCheckoutController;
use App\Http\Helpers\MegaMailer;
use App\Http\Helpers\VendorPermissionHelper;
use App\Models\BasicSettings\Basic;
use App\Models\Membership;
use App\Models\Package;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Fluent;
use Session;

class NowpaymentController extends Controller
{
    public  $base_url;
    public  $api_key;
    public  $public_key;

    public function __construct()
    {
        $this->base_url = env("NOWPAYMENT_URL");
        $this->api_key = env("NOWPAYMENT_API_KEY");
        $this->public_key = env("NOWPAYMENT_PUBLIC_KEY");
    }

    public function createNowPayment($request, $amount, $title, $success_url, $cancel_url, $ipn_url)
    {
        $order_id = VendorPermissionHelper::uniqidReal(5);
        $requestData = $request->except('_token');
        $requestData['title'] = $title;
        $requestData['order_id'] = $order_id;
        $requestData['status'] = 0;
        $requestData['nowpayment_request_data'] = json_encode($requestData);

        $response = Http::withHeaders([
            'x-api-key' => $this->api_key,
            'Content-Type' => 'application/json',
        ])->post($this->base_url . '/invoice', [
            'price_amount' => $amount,
            'price_currency' => 'USD',
            'order_id' => $order_id,
            'order_description' => $title,
            'ipn_callback_url' => null,
            'success_url' => $success_url,
            'cancel_url' => $cancel_url
        ]);

        $invoice = $response->json();

        if ($response->successful() && isset($invoice['invoice_url'])) {

            $checkout = new VendorCheckoutController();
            $bs = Basic::first();
            $transaction_details = "";
            $transaction_id =  $invoice['id'];
            $amount = $requestData['price'];
            $password = uniqid('qrcode');
            $requestData['nowpayment_invoice_id'] = $invoice['id'];
            $checkout->store($requestData, $transaction_id, $transaction_details, $amount, $bs, $password);

            return redirect($invoice['invoice_url']);
        } else {
            Session::flash('warning', 'Failed to create invoice.');
            return back();
        }
    }

    public function paymentHandleIpn(Request $request)
    {
        $responseData = $request->all();
        \Log::info('NOWPayments IPN:', $responseData);

        $bs = Basic::first();
        $requestData = Session::get('request');
        $nowpayment_invoice_id = Session::get('nowpayment_invoice_id');

        //for extend
        if (array_key_exists('payment_status', $responseData) && array_key_exists('price', $requestData)  && $responseData['payment_status'] == 'finished' && $responseData['invoice_id'] == $nowpayment_invoice_id) {

            $checkout = new VendorCheckoutController();
            $bs = Basic::first();
            $transaction_details = json_encode($responseData);
            $transaction_id = $nowpayment_invoice_id;
            $requestData['status'] = 1;
            $amount = $requestData['price'];
            $password = uniqid('qrcode');
            $vendor = $checkout->store($requestData, $transaction_id, $transaction_details, $amount, $bs, $password);

            // Find your order
            $lastMemb = Membership::where('vendor_id', $vendor->id)->orderBy('id', 'DESC')->first();
            $activation = Carbon::parse($lastMemb->start_date);
            $expire = Carbon::parse($lastMemb->expire_date);
            $package = Package::find($lastMemb->package_id);

            $file_name = $this->makeInvoice($requestData, "extend", $vendor, $password, $amount, $requestData["payment_method"], $vendor->phone, $bs->base_currency_symbol_position, $bs->base_currency_symbol, $bs->base_currency_text, $transaction_id, $package->title, $lastMemb);

            // then, update the invoice field info in database 
            $lastMemb->update(
                [
                    'invoice' => $file_name,
                ]
            );

            $mailer = new MegaMailer();
            $mailData = [
                'toMail' => $vendor->email,
                'toName' => $vendor->fname,
                'username' => $vendor->username,
                'package_title' => $package->title,
                'package_price' => ($bs->base_currency_text_position == 'left' ? $bs->base_currency_text . ' ' : '') . $package->price . ($bs->base_currency_text_position == 'right' ? ' ' . $bs->base_currency_text : ''),
                'activation_date' => $activation->toFormattedDateString(),
                'expire_date' => Carbon::parse($expire->toFormattedDateString())->format('Y') == '9999' ? 'Lifetime' : $expire->toFormattedDateString(),
                'membership_invoice' => $file_name,
                'website_title' => $bs->website_title,
                'templateType' => 'package_purchase',
                'type' => 'membershipExtend'
            ];
            $mailer->mailFromAdmin($mailData);

            Session::forget('request');
            Session::forget('nowpayment_invoice_id');
        }

        return response()->json(['message' => 'OK']);
    }

    public function paymentCancel(Request $request)
    {
        $misc = new MiscellaneousController();
        $information['bgImg'] = $misc->getBreadcrumb();
        return view('frontend.cancel', $information);
    }

    public function currentPaymentActivity($paymentId)
    {
        $response = Http::withHeaders([
            'x-api-key' => env('NOWPAYMENT_API_KEY'),
        ])->get('https://api.nowpayments.io/v1/payment/' . $paymentId);
        return $response->json();
    }

    public function paymentSuccess(Request $request)
    {
        $information = [];

        $responseData = $this->currentPaymentActivity($request['NP_id']);


        if (is_array($responseData) && array_key_exists('invoice_id', $responseData)) {

            $invoice_id = $responseData['invoice_id'];
            $payment_id = $responseData['payment_id'];
            
            $membership = Membership::where('nowpayment_invoice_id', $invoice_id)->first();
            if (!$membership) {
                \Log::error('Membership not found for invoice: ' . $invoice_id);
                abort(404);
            }

            $membership->transaction_id = $payment_id;
            $membership->save();

            $bs = Basic::first();
            $package = Package::find($membership->package_id);

            $vendor = Vendor::find($membership->vendor_id);

            if (!$bs || !$package || !$vendor) {
                \Log::error('Missing essential data for email sending.', compact('bs', 'package', 'vendor'));
                abort(404);
            }

            $activation = Carbon::parse($membership->start_date);
            $expire = Carbon::parse($membership->expire_date);

            $mailData = [
                'toMail' => $vendor->email,
                'toName' => $vendor->fname,
                'username' => $vendor->username,
                'package_title' => $package->title,
                'package_price' => ($bs->base_currency_text_position == 'left' ? $bs->base_currency_text . ' ' : '') . $package->price . ($bs->base_currency_text_position == 'right' ? ' ' . $bs->base_currency_text : ''),
                'activation_date' => $activation->toFormattedDateString(),
                'expire_date' => $expire->format('Y') == '9999' ? 'Lifetime' : $expire->toFormattedDateString(),
                'website_title' => $bs->website_title,
                'templateType' => 'package_purchase_pending',
                'type' => 'membershipExtend'
            ];
            (new MegaMailer())->mailFromAdmin($mailData);
            $information['bgImg'] = (new MiscellaneousController())->getBreadcrumb();
            return view('frontend.success', $information);
        }
        return redirect()->route('nowpayment.payment.cancel');
    }


    public function nowPaymentCronJob(Request $request)
    {
        \Log::info("run cron job");
       try {
            $nowPaymentMemberships = Membership::where([
                'payment_method' => 'NOWPayments',
                'status' => 0,
            ])->whereNotNull('transaction_id')->get();
            foreach ($nowPaymentMemberships as $membership) {
                $activation = Carbon::parse($membership->start_date);
                $expire = Carbon::parse($membership->expire_date);
                $package = Package::find($membership->package_id);
                $bs = Basic::first();
                $transaction_id = $membership->transaction_id;
                $amount = $membership->price;
                $password = uniqid('qrcode');
                $vendor = Vendor::find($membership->vendor_id);
                $paymentId = (int) $membership->transaction_id;
                $responseData = $this->currentPaymentActivity($paymentId);

                if (array_key_exists('payment_status', $responseData) && $responseData['payment_status'] == 'finished') {
                    $requestData = new Fluent(json_decode($membership->nowpayment_request_data));

                    $file_name = $this->makeInvoice($requestData, "extend", $vendor, $password, $amount, $requestData["payment_method"], $vendor->phone, $bs->base_currency_symbol_position, $bs->base_currency_symbol, $bs->base_currency_text, $transaction_id, $package->title, $membership);
                    $membership->update(
                        [
                            'invoice' => $file_name,
                            'status' => 1
                        ]
                    );
                    $mailData = [
                        'toMail' => $vendor->email,
                        'toName' => $vendor->fname,
                        'username' => $vendor->username,
                        'package_title' => $package->title,
                        'package_price' => ($bs->base_currency_text_position == 'left' ? $bs->base_currency_text . ' ' : '') . $package->price . ($bs->base_currency_text_position == 'right' ? ' ' . $bs->base_currency_text : ''),
                        'activation_date' => $activation->toFormattedDateString(),
                        'expire_date' => Carbon::parse($expire->toFormattedDateString())->format('Y') == '9999' ? 'Lifetime' : $expire->toFormattedDateString(),
                        'membership_invoice' => $file_name,
                        'website_title' => $bs->website_title,
                        'templateType' => 'package_purchase',
                        'type' => 'membershipExtend'
                    ];
                    $mailer = new MegaMailer();
                    $mailer->mailFromAdmin($mailData);
                }
            }
       } catch (\Exception $e) {
         \Log::info($e->getMessage());
       }
    }
}
