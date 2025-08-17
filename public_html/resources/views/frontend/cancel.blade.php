@extends('frontend.layout')

@section('pageHeading')
    {{ __('Payment Cancel') }}
@endsection

@section('content')
    @includeIf('frontend.partials.breadcrumb', [
        'breadcrumb' => $bgImg->breadcrumb,
        'title' => __('Payment Cancel'),
    ])

    <div class="row">
        <div class="col-12 col-sm-6 mx-auto">
            <div class="card card-body d-flex flex-column align-items-center border border-2 my-5 mx-4 p-5 border-rounded">
                <div class="mb-3">
                    <i class="fas fa-times px-4 py-3 rounded-circle bg-danger text-white" style="font-size:40px"></i>
                </div>
                <h1>{{ __('Cancel') }}</h1>
                <p class="mb-0">{{ __('Your payment is cancel.') }}</p>
                <a href="{{ route('vendor.dashboard') }}" class="btn btn-primary btn-md mt-4">
                   {{ __('Go To Dashboard')}}
                </a>
            </div>
        </div>
    </div>
@endsection
