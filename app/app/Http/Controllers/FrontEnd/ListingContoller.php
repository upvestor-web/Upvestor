<?php

namespace App\Http\Controllers\FrontEnd;

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Controller;
use App\Http\Helpers\GeoSearch;
use App\Models\Admin;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Aminite;
use App\Models\BasicSettings\Basic;
use App\Models\BasicSettings\MailTemplate;
use App\Models\BusinessHour;
use App\Models\Listing\Listing;
use App\Models\Listing\ListingContent;
use App\Models\Listing\ListingFaq;
use App\Models\Listing\ListingFeature;
use App\Models\Listing\ListingImage;
use App\Models\Listing\ListingMessage;
use App\Models\Listing\ListingProduct;
use App\Models\Listing\ListingReview;
use App\Models\Listing\ListingSocialMedia;
use App\Models\Listing\ProductMessage;
use App\Models\ListingCategory;
use App\Models\Location\City;
use App\Models\Location\Country;
use App\Models\Location\State;
use App\Models\Vendor;
use App\Models\VendorInfo;
use App\Models\Visitor;
use Config;
use DB;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;

class ListingContoller extends Controller
{
  public function getState(Request $request)
  {
    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();
    $data = [];
    if ($request->id) {
      $data['states'] = State::where('country_id', $request->id)->get();
      $data['cities'] = City::where('country_id', $request->id)->get();
    }
    return $data;
  }

  public function getAddress(Request $request)
  {
    if ($request->country_id) {
      $country = Country::Where('id', $request->country_id)->first()
        ->name;
    }
    if ($request->state_id) {
      $state = State::Where('id', $request->state_id)->first()
        ->name;
    }
    if ($request->city_id) {
      $city = City::Where('id', $request->city_id)->first()
        ->name;
    }
    $address = '';
    if ($request->city_id) {
      if ($city) {
        $address .= $city;
      }
    }
    if ($request->state_id) {
      if ($state) {
        $address .= ($address ? ', ' : '') . $state;
      }
    }
    if ($request->country_id) {
      if ($country) {
        $address .= ($address ? ', ' : '') . $country;
      }
    }

    return $address;
  }

  public function getCity(Request $request)
  {
    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();
    if ($request->id) {
      $data = City::where('state_id', $request->id)->get();
    } else {
      $data = City::where('language_id', $language->id)->get();
    }
    return $data;
  }

  public function index(Request $request)
  {
    $view = Basic::query()->pluck('listing_view')->first();
    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();

    $information['bgImg'] = $misc->getBreadcrumb();

    $information['pageHeading'] = $misc->getPageHeading($language);

    $information['language'] = $language;
    $information['seoInfo'] = $language->seoInfo()->select('meta_keyword_listings', 'meta_description_listings')->first();

    $information['currencyInfo'] = $this->getCurrencyInfo();

    $title = $location = $category_id = $max_val = $min_val = $city = $address = null;

    $listingIds = [];
    if ($request->filled('title')) {
      $title = $request->title;
      $listing_contents = ListingContent::where('language_id', $language->id)
        ->where('title', 'like', '%' . $title . '%')
        ->get()
        ->pluck('listing_id');
      foreach ($listing_contents as $listing_content) {
        if (!in_array($listing_content, $listingIds)) {
          array_push($listingIds, $listing_content);
        }
      }
    }

    $cityIds = [];
    if ($request->filled('city')) {
      $city = $request->city;
      $city_content = City::where([['language_id', $language->id], ['slug', $city]])->first();

      if (!empty($city_content)) {
        $city_id = $city_content->id;
        $listing_contents = ListingContent::where('language_id', $language->id)
          ->where('city_id', $city_id)
          ->get()
          ->pluck('listing_id');
        foreach ($listing_contents as $listing_content) {
          if (!in_array($listing_content, $cityIds)) {
            array_push($cityIds, $listing_content);
          }
        }
      }
    }

    //search by location
    $locationIds = [];
    $lat_long = [];
    $bs = Basic::select('google_map_api_key_status', 'radius', 'google_map_api_key')->first();
    $radius = $bs->google_map_api_key_status == 1 ? $bs->radius : 5000;

    if ($request->filled('location')) {
      $location = $request->location;
      if ($bs->google_map_api_key_status == 1) {
        $lat_long = GeoSearch::getCoordinates($location, $bs->google_map_api_key);
      } else {
        $listingIds = ListingContent::Where('language_id', $language->id)
          ->where('address', 'like', '%' . $location . '%')
          ->distinct()
          ->pluck('listing_id')
          ->toArray();
        $locationIds = Listing::whereIn('id', $listingIds)->select('latitude', 'longitude')->first()->toArray();
      }
    }


    $category_listingIds = [];
    if ($request->filled('category_id')) {
      $category = $request->category_id;
      $category_content = ListingCategory::where([['language_id', $language->id], ['slug', $category]])->first();

      if (!empty($category_content)) {
        $category_id = $category_content->id;
        $contents = ListingContent::where('language_id', $language->id)
          ->where('category_id', $category_id)
          ->get()
          ->pluck('listing_id');
        foreach ($contents as $content) {
          if (!in_array($content, $category_listingIds)) {
            array_push($category_listingIds, $content);
          }
        }
      }
    }

    $priceIds = [];
    if ($request->filled('min_val') && $request->filled('max_val')) {
      $min_val = intval($request->min_val);
      $max_val = intval($request->max_val);

      $price_products = DB::table('listings')
        ->select('*')
        ->where(function ($query) use ($min_val, $max_val) {
          $query->where('min_price', '>=', $min_val)
            ->where('max_price', '<=', $max_val);
        })
        ->orWhere(function ($query) use ($min_val, $max_val) {
          $query->where('min_price', '<=', $min_val)
            ->where('max_price', '>=', $max_val);
        })
        ->orWhereNot(function ($query) use ($min_val, $max_val) {
          $query->where('max_price', '<', $min_val)
            ->orWhere('min_price', '>', $max_val);
        })
        ->get()
        ->pluck('id');
      foreach ($price_products as $product) {
        if (!in_array($product, $priceIds)) {
          array_push($priceIds, $product);
        }
      }
    }


    if ($request->filled('sort')) {
      switch ($request['sort']) {
        case 'old':
          $order_by_column = 'listings.id';
          $order = 'asc';
          break;
        case 'high':
          $order_by_column = 'listings.max_price';
          $order = 'desc';
          break;
        case 'low':
          $order_by_column = 'listings.min_price';
          $order = 'asc';
          break;
        case 'close-by':
        case 'distance-away':
          // These will be handled after distance calculation
          $order_by_column = 'distance';
          $order = $request['sort'] == 'close-by' ? 'asc' : 'desc';
          break;
        default: // 'new' or others
          $order_by_column = 'listings.id';
          $order = 'desc';
      }
    } else {
      $order_by_column = 'listings.id';
      $order = 'desc';
    }


    $featured_contents = ListingContent::join('listings', 'listings.id', '=', 'listing_contents.listing_id')
      ->Join('feature_orders', 'listings.id', '=', 'feature_orders.listing_id')
      ->join('listing_categories', 'listing_categories.id', '=', 'listing_contents.category_id')
      ->where('listing_contents.language_id', $language->id)
      ->where('feature_orders.order_status', '=', 'completed')
      ->where([
        ['listings.status', '=', '1'],
        ['listings.visibility', '=', '1']
      ])
      ->whereDate('feature_orders.end_date', '>=', Carbon::now()->format('Y-m-d'))
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where(function ($query) {
            $query->where([
              ['memberships.status', '=', 1],
              ['memberships.start_date', '<=', now()->format('Y-m-d')],
              ['memberships.expire_date', '>=', now()->format('Y-m-d')],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('vendors', 'listings.vendor_id', '=', 'vendors.id')
          ->where(function ($query) {
            $query->where([
              ['vendors.status', '=', 1],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when($title, function ($query) use ($listingIds) {
        return $query->whereIn('listings.id', $listingIds);
      })
      ->when($category_id, function ($query) use ($category_listingIds) {
        return $query->whereIn('listings.id', $category_listingIds);
      })
      ->when($min_val && $max_val, function ($query) use ($priceIds) {
        return $query->whereIn('listings.id', $priceIds);
      })
      ->when($city, function ($query) use ($cityIds) {
        return $query->whereIn('listings.id', $cityIds);
      })
      ->when(count($locationIds) > 0, function ($query) use ($locationIds, $radius) {
        if (is_null($locationIds)) {
          return $query->whereRaw('1=0');
        }
        return $query->whereRaw("
            (6371000 * acos(
            cos(radians(?)) *
            cos(radians(listings.latitude)) *
            cos(radians(listings.longitude) - radians(?)) +
            sin(radians(?)) *
            sin(radians(listings.latitude))
            )) < ?
            ", [$locationIds['latitude'], $locationIds['longitude'], $locationIds['latitude'], $radius]);
      })
      ->select(
        'listings.*',
        'listing_contents.title',
        'listing_contents.slug',
        'listing_contents.summary',
        'listing_contents.category_id',
        'listing_contents.city_id',
        'listing_contents.state_id',
        'listing_contents.country_id',
        'listing_contents.description',
        'listing_contents.address',
        'listing_categories.name as category_name',
        'listing_categories.icon as icon',
        'feature_orders.listing_id as feature_order_listing_id'
      )
      ->inRandomOrder()
      ->get();
    if ($bs->google_map_api_key_status == 1 &&  is_array($lat_long) && array_key_exists('lat', $lat_long) && array_key_exists('lng', $lat_long)) {

      $featured_contents = $featured_contents->transform(function ($item) use ($lat_long) {
        $item->distance = GeoSearch::getDistance($item->latitude, $item->longitude, $lat_long['lat'], $lat_long['lng']);
        return $item;
      })->filter(function ($item) use ($bs) {
        $item = floatval($item->distance) <=  $bs->radius; //calculate by meters
        return $item;
      })->values()
        ->sortBy('distance')
        ->take(3);
    } else {
      $featured_contents = $featured_contents->take(3);
    }

    $totalFeatured_content = Count($featured_contents);

    $featured_contentsIds = [];
    if ($featured_contents) {

      foreach ($featured_contents as $content) {
        if (!in_array($content->id, $featured_contentsIds)) {
          array_push($featured_contentsIds, $content->id);
        }
      }
    }

    $listing_contents = ListingContent::join('listings', 'listings.id', '=', 'listing_contents.listing_id')
      ->join('listing_categories', 'listing_categories.id', '=', 'listing_contents.category_id')
      ->where('listing_contents.language_id', $language->id)
      ->where([
        ['listings.status', '=', '1'],
        ['listings.visibility', '=', '1']
      ])
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where(function ($query) {
            $query->where([
              ['memberships.status', '=', 1],
              ['memberships.start_date', '<=', now()->format('Y-m-d')],
              ['memberships.expire_date', '>=', now()->format('Y-m-d')],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('vendors', 'listings.vendor_id', '=', 'vendors.id')
          ->where(function ($query) {
            $query->where([
              ['vendors.status', '=', 1],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when($title, function ($query) use ($listingIds) {
        return $query->whereIn('listings.id', $listingIds);
      })
      ->when($category_id, function ($query) use ($category_listingIds) {
        return $query->whereIn('listings.id', $category_listingIds);
      })
      ->when($min_val && $max_val, function ($query) use ($priceIds) {
        return $query->whereIn('listings.id', $priceIds);
      })
      ->when($city, function ($query) use ($cityIds) {
        return $query->whereIn('listings.id', $cityIds);
      })
      ->when($featured_contents, function ($query) use ($featured_contentsIds) {
        return $query->whereNotIn('listings.id', $featured_contentsIds);
      })
      ->when(count($locationIds) > 0, function ($query) use ($locationIds, $radius) {
        if (is_null($locationIds)) {
          return $query->whereRaw('1=0');
        }
        return $query->whereRaw("
            (6371000 * acos(
            cos(radians(?)) *
            cos(radians(listings.latitude)) *
            cos(radians(listings.longitude) - radians(?)) +
            sin(radians(?)) *
            sin(radians(listings.latitude))
            )) < ?
           ", [$locationIds['latitude'], $locationIds['longitude'], $locationIds['latitude'], $radius]);
      })
      ->select(
        'listings.*',
        'listing_contents.title',
        'listing_contents.slug',
        'listing_contents.summary',
        'listing_contents.category_id',
        'listing_contents.city_id',
        'listing_contents.state_id',
        'listing_contents.country_id',
        'listing_contents.description',
        'listing_contents.address',
        'listing_categories.name as category_name',
        'listing_categories.icon as icon',
      )
      ->orderBy($order_by_column, $order)
      ->get();

    $listingQuery = $listing_contents;
    if ($totalFeatured_content == 3) {
      $perPage = 9;
    } elseif ($totalFeatured_content == 2) {
      $perPage = 10;
    } elseif ($totalFeatured_content == 1) {
      $perPage = 11;
    } else {
      $perPage = 12;
    }

    if ($bs->google_map_api_key_status == 1 &&  is_array($lat_long) && array_key_exists('lat', $lat_long) && array_key_exists('lng', $lat_long)) {
      $listing_contents = $listing_contents->map(function ($item) use ($lat_long) {
        $item->distance = GeoSearch::getDistance($item->latitude, $item->longitude, $lat_long['lat'], $lat_long['lng']);
        return $item;
      })->filter(function ($item) use ($bs) {
        $item = floatval($item->distance) <= $bs->radius;
        return $item;
      });


      if ($order === 'close-by') {
        $listing_contents = $listing_contents->sortBy('distance'); // Nearest first
      } elseif ($order === 'distance-away') {
        $listing_contents = $listing_contents->sortByDesc('distance'); // Farthest first
      } else {
        $listing_contents = $listing_contents->sortBy('distance');
      }
      $page = $request->query('page');
      $offset = ($page - 1) * $perPage;
      $listingQuery = $listing_contents;

      $paginated = new LengthAwarePaginator(
        $listing_contents->slice($offset, $perPage)->values(),
        $listing_contents->count(),
        $perPage,
        $page,
        ['path' => request()->url(), 'query' => request()->query()]
      );
      $listing_contents =  $paginated;
    } else {
      $page = $request->query('page');
      $offset = ($page - 1) * $perPage;
      $listing_contents = $listing_contents->slice($offset, $perPage);
    }

    $information['listingQuery'] = $listingQuery;
    $information['listing_contents'] = $listing_contents;
    $information['featured_contents'] = $featured_contents;
    $information['perPage'] = $perPage;
    $information['listingbs'] = $bs;


    $allCategories = ListingCategory::where('language_id', $language->id)->where('status', 1)
      ->orderBy('serial_number', 'asc')->get();

    $information['categories'] = $allCategories->take(10);
    $information['hasMore'] = $allCategories->count() > 10;

    $information['vendors'] = Vendor::join('memberships', 'vendors.id', '=', 'memberships.vendor_id')
      ->where([
        ['memberships.status', '=', 1],
        ['memberships.start_date', '<=', Carbon::now()->format('Y-m-d')],
        ['memberships.expire_date', '>=', Carbon::now()->format('Y-m-d')]
      ])
      ->get();


    $information['aminites'] = Aminite::where('language_id', $language->id)
      ->orderBy('updated_at', 'asc')->get();

    $information['countries'] = Country::where('language_id', $language->id)
      ->orderBy('id', 'asc')->get();

    $information['states'] = State::where('language_id', $language->id)
      ->orderBy('id', 'asc')->get();

    if ($request->city) {
      $searchCity = City::where([['language_id', $language->id], ['name', $request->city]]);

      if ($searchCity->exists()) {
        $information['searchCity'] = $searchCity->first()->name;
      }
    }

    $information['min'] = Listing::where([
      ['listings.status', '=', '1'],
      ['listings.visibility', '=', '1']
    ])
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where(function ($query) {
            $query->where([
              ['memberships.status', '=', 1],
              ['memberships.start_date', '<=', now()->format('Y-m-d')],
              ['memberships.expire_date', '>=', now()->format('Y-m-d')],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->min('listings.min_price');
    $information['max'] = Listing::where([
      ['listings.status', '=', '1'],
      ['listings.visibility', '=', '1']
    ])
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where(function ($query) {
            $query->where([
              ['memberships.status', '=', 1],
              ['memberships.start_date', '<=', now()->format('Y-m-d')],
              ['memberships.expire_date', '>=', now()->format('Y-m-d')],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })->max('max_price');

    if ($view == 0) {
      return view('frontend.listing.listing-map', $information);
    } elseif ($view == 1) {
      return view('frontend.listing.listing-gird', $information);
    } else {
      return view('frontend.listing.listing-list', $information);
    }
  }

  //search country
  public function getCountry(Request $request)
  {
    $search = $request->input('search');
    $page = $request->input('page', 1);
    $pageSize = 10;

    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();
    $query = Country::where('language_id', $language->id);

    if ($search) {
      $query->where('name', 'like', "%{$search}%");
    }

    // Add pagination
    $countries = $query->skip(($page - 1) * $pageSize)
      ->take($pageSize + 1)
      ->get(['id', 'name']);


    // Check if there's more data
    $hasMore = count($countries) > $pageSize;
    $results = $hasMore ? $countries->slice(0, $pageSize) : $countries;

    return response()->json([
      'results' => $results,
      'more' => $hasMore
    ]);
  }

  public function getSearchCity(Request $request)
  {
    $search = $request->input('search');
    $page = $request->input('page', 1);
    $pageSize = 10;

    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();

    $query = City::where('language_id', $language->id);

    if ($search) {
      $query->where('name', 'like', "%{$search}%");
    }

    // Add pagination
    $cities = $query->skip(($page - 1) * $pageSize)
      ->take($pageSize + 1)
      ->get(['id', 'name']);

    // Check if there's more data
    $hasMore = count($cities) > $pageSize;
    $results = $hasMore ? $cities->slice(0, $pageSize) : $cities;

    return response()->json([
      'results' => $results,
      'more' => $hasMore
    ]);
  }

  public function searchSate(Request $request)
  {
    $search = $request->input('search');
    $page = $request->input('page', 1);
    $pageSize = 10;

    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();

    $query = State::where('language_id', $language->id);

    if ($search) {
      $query->where('name', 'like', "%{$search}%");
    }

    // Add pagination
    $cities = $query->skip(($page - 1) * $pageSize)
      ->take($pageSize + 1)
      ->get(['id', 'name']);

    // Check if there's more data
    $hasMore = count($cities) > $pageSize;
    $results = $hasMore ? $cities->slice(0, $pageSize) : $cities;

    return response()->json([
      'results' => $results,
      'more' => $hasMore
    ]);
  }

  public function search_listing(Request $request)
  {
    $view = Basic::query()->pluck('listing_view')->first();
    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();
    $information['language'] = $language;
    $information['seoInfo'] = $language->seoInfo()->select('meta_keyword_listings', 'meta_description_listings')->first();

    $information['currencyInfo'] = $this->getCurrencyInfo();
    $title = $location = $category_id = $max_val = $min_val  = $ratings = $amenitie = $vendor = $country = $state = $city = null;

    $listingIds = [];
    if ($request->filled('title')) {
      $title = $request->title;
      $listing_contents = ListingContent::where('language_id', $language->id)
        ->where('title', 'like', '%' . $title . '%')
        ->get()
        ->pluck('listing_id');
      foreach ($listing_contents as $listing_content) {
        if (!in_array($listing_content, $listingIds)) {
          array_push($listingIds, $listing_content);
        }
      }
    }
    $countryIds = [];
    if ($request->filled('country')) {
      $country = $request->country;
      $listing_contents = ListingContent::where('language_id', $language->id)
        ->where('country_id', $country)
        ->get()
        ->pluck('listing_id');
      foreach ($listing_contents as $listing_content) {
        if (!in_array($listing_content, $countryIds)) {
          array_push($countryIds, $listing_content);
        }
      }
    }
    $stateIds = [];
    if ($request->filled('state')) {
      $state = $request->state;
      $listing_contents = ListingContent::where('language_id', $language->id)
        ->where('state_id', $state)
        ->get()
        ->pluck('listing_id');
      foreach ($listing_contents as $listing_content) {
        if (!in_array($listing_content, $stateIds)) {
          array_push($stateIds, $listing_content);
        }
      }
    }

    $cityIds = [];
    if ($request->filled('city')) {
      $city = $request->city;
      $city_content = City::where([['language_id', $language->id], ['slug', $city]])->first();

      if (!empty($city_content)) {
        $city_id = $city_content->id;
        $listing_contents = ListingContent::where('language_id', $language->id)
          ->where('city_id', $city_id)
          ->get()
          ->pluck('listing_id');
        foreach ($listing_contents as $listing_content) {
          if (!in_array($listing_content, $cityIds)) {
            array_push($cityIds, $listing_content);
          }
        }
      }
    }

    $vendorIds = [];
    if ($request->filled('vendor')) {
      $vendor = $vendor == 'admin' ? 0 : $request->vendor;
      $listing_contents = Listing::where('vendor_id', $vendor)
        ->get()
        ->pluck('id');
      foreach ($listing_contents as $listing_content) {
        if (!in_array($listing_content, $vendorIds)) {
          array_push($vendorIds, $listing_content);
        }
      }
    }

    //search by location
    $locationIds = [];
    $lat_long = [];
    $bs = Basic::select('google_map_api_key_status', 'radius', 'google_map_api_key')->first();
    $radius = $bs->google_map_api_key_status == 1 ? $bs->radius : 5000;

    if ($request->filled('location_val')) {
      $location = $request->location_val;
      if ($bs->google_map_api_key_status == 1) {
        $lat_long = GeoSearch::getCoordinates($location, $bs->google_map_api_key);
      } else {
        $listingIds = ListingContent::Where('language_id', $language->id)
          ->where('address', 'like', '%' . $location . '%')
          ->distinct()
          ->pluck('listing_id')
          ->toArray();
        $locationIds = Listing::whereIn('id', $listingIds)->select('latitude', 'longitude')->first()->toArray();
      }
    }
    $category_listingIds = [];
    if ($request->filled('category_id')) {
      $category = $request->category_id;
      $category_content = ListingCategory::where([['language_id', $language->id], ['slug', $category]])->first();
      $amenitesByCategories = Aminite::where('category_id', $category_content->id)->where('language_id', $language->id)->get();

      if (!empty($category_content)) {
        $category_id = $category_content->id;
        $contents = ListingContent::where('language_id', $language->id)
          ->where('category_id', $category_id)
          ->get()
          ->pluck('listing_id');
        foreach ($contents as $content) {
          if (!in_array($content, $category_listingIds)) {
            array_push($category_listingIds, $content);
          }
        }
      }
    }

    $priceIds = [];
    if ($request->filled('min_val') && $request->filled('max_val')) {
      $min_val = intval($request->min_val);
      $max_val = intval($request->max_val);

      $price_products = DB::table('listings')
        ->select('*')
        ->where(function ($query) use ($min_val, $max_val) {
          $query->where('min_price', '>=', $min_val)
            ->where('max_price', '<=', $max_val);
        })
        ->orWhere(function ($query) use ($min_val, $max_val) {
          $query->where('min_price', '<=', $min_val)
            ->where('max_price', '>=', $max_val);
        })
        ->orWhereNot(function ($query) use ($min_val, $max_val) {
          $query->where('max_price', '<', $min_val)
            ->orWhere('min_price', '>', $max_val);
        })
        ->get()
        ->pluck('id');
      foreach ($price_products as $product) {
        if (!in_array($product, $priceIds)) {
          array_push($priceIds, $product);
        }
      }
    }


    $ratingIds = [];
    if ($request->filled('ratings')) {
      $ratings = $request->ratings;
      $contents = Listing::where('average_rating', '>=', $ratings)
        ->get()
        ->pluck('id');
      foreach ($contents as $content) {
        if (!in_array($content, $ratingIds)) {
          array_push($ratingIds, $content);
        }
      }
    }

    $amenitieIds = [];
    if ($request->filled('amenitie')) {
      $amenitie = $request->amenitie;
      $array = explode(',', $amenitie);

      $contents = ListingContent::where('language_id', $language->id)
        ->get(['listing_id', 'aminities']);

      foreach ($contents as $content) {
        $aminities = (json_decode($content->aminities));
        $listingId = $content->listing_id;
        $diff1 = array_diff($array, $aminities);
        $diff2 = array_diff($array, $aminities);

        if (empty($diff1) && empty($diff2)) {

          array_push($amenitieIds, $listingId);
        }
      }
    }

    // Sorting
    if ($request->filled('sort')) {
      switch ($request['sort']) {
        case 'old':
          $order_by_column = 'listings.id';
          $order = 'asc';
          break;
        case 'high':
          $order_by_column = 'listings.max_price';
          $order = 'desc';
          break;
        case 'low':
          $order_by_column = 'listings.min_price';
          $order = 'asc';
          break;
        default: // 'new' or others
          $order_by_column = 'listings.id';
          $order = 'desc';
      }
    } else {
      $order_by_column = 'listings.id';
      $order = 'desc';
    }

    $featured_contents = ListingContent::join('listings', 'listings.id', '=', 'listing_contents.listing_id')
      ->Join('feature_orders', 'listings.id', '=', 'feature_orders.listing_id')
      ->join('listing_categories', 'listing_categories.id', '=', 'listing_contents.category_id')
      ->where('listing_contents.language_id', $language->id)
      ->where('feature_orders.order_status', '=', 'completed')
      ->where([
        ['listings.status', '=', '1'],
        ['listings.visibility', '=', '1']
      ])
      ->whereDate('feature_orders.end_date', '>=', Carbon::now()->format('Y-m-d'))
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where(function ($query) {
            $query->where([
              ['memberships.status', '=', 1],
              ['memberships.start_date', '<=', now()->format('Y-m-d')],
              ['memberships.expire_date', '>=', now()->format('Y-m-d')],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('vendors', 'listings.vendor_id', '=', 'vendors.id')
          ->where(function ($query) {
            $query->where([
              ['vendors.status', '=', 1],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })


      ->when($title, function ($query) use ($listingIds) {
        return $query->whereIn('listings.id', $listingIds);
      })
      ->when($vendor, function ($query) use ($vendorIds) {
        return $query->whereIn('listings.id', $vendorIds);
      })
      ->when($category_id, function ($query) use ($category_listingIds) {
        return $query->whereIn('listings.id', $category_listingIds);
      })
      ->when($min_val && $max_val, function ($query) use ($priceIds) {
        return $query->whereIn('listings.id', $priceIds);
      })
      ->when($ratings, function ($query) use ($ratingIds) {
        return $query->whereIn('listings.id', $ratingIds);
      })
      ->when($amenitie, function ($query) use ($amenitieIds) {
        return $query->whereIn('listings.id', $amenitieIds);
      })
      ->when($country, function ($query) use ($countryIds) {
        return $query->whereIn('listings.id', $countryIds);
      })
      ->when($state, function ($query) use ($stateIds) {
        return $query->whereIn('listings.id', $stateIds);
      })
      ->when($city, function ($query) use ($cityIds) {
        return $query->whereIn('listings.id', $cityIds);
      })
      ->when(count($locationIds) > 0, function ($query) use ($locationIds, $radius) {
        if (is_null($locationIds)) {
          return $query->whereRaw('1=0');
        }
        return $query->whereRaw("
            (6371000 * acos(
            cos(radians(?)) *
            cos(radians(listings.latitude)) *
            cos(radians(listings.longitude) - radians(?)) +
            sin(radians(?)) *
            sin(radians(listings.latitude))
            )) < ?
            ", [$locationIds['latitude'], $locationIds['longitude'], $locationIds['latitude'], $radius]);
      })
      ->select(
        'listings.*',
        'listing_contents.title',
        'listing_contents.slug',
        'listing_contents.summary',
        'listing_contents.category_id',
        'listing_contents.city_id',
        'listing_contents.state_id',
        'listing_contents.country_id',
        'listing_contents.description',
        'listing_contents.address',
        'listing_categories.name as category_name',
        'listing_categories.icon as icon',
        'feature_orders.listing_id as feature_order_listing_id'
      )
      ->inRandomOrder()
      ->get();

    if ($bs->google_map_api_key_status == 1 &&  is_array($lat_long) && array_key_exists('lat', $lat_long) && array_key_exists('lng', $lat_long)) {

      $featured_contents = $featured_contents->transform(function ($item) use ($lat_long) {
        $item->distance = GeoSearch::getDistance($item->latitude, $item->longitude, $lat_long['lat'], $lat_long['lng']);
        return $item;
      })->filter(function ($item) use ($bs) {
        $item = floatval($item->distance) <=  $bs->radius; //calculate by meters
        return $item;
      })->values()
        ->sortBy('distance')
        ->take(3);
    } else {
      $featured_contents = $featured_contents->take(3);
    }


    $totalFeatured_content = Count($featured_contents);
    $featured_contentsIds = [];
    if ($featured_contents) {

      foreach ($featured_contents as $content) {
        if (!in_array($content->id, $featured_contentsIds)) {
          array_push($featured_contentsIds, $content->id);
        }
      }
    }

    $listing_contents = ListingContent::join('listings', 'listings.id', '=', 'listing_contents.listing_id')
      ->join('listing_categories', 'listing_categories.id', '=', 'listing_contents.category_id')
      ->where('listing_contents.language_id', $language->id)
      ->where([
        ['listings.status', '=', '1'],
        ['listings.visibility', '=', '1']
      ])
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where(function ($query) {
            $query->where([
              ['memberships.status', '=', 1],
              ['memberships.start_date', '<=', now()->format('Y-m-d')],
              ['memberships.expire_date', '>=', now()->format('Y-m-d')],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when('listings.vendor_id' != "0", function ($query) {
        return $query->leftJoin('vendors', 'listings.vendor_id', '=', 'vendors.id')
          ->where(function ($query) {
            $query->where([
              ['vendors.status', '=', 1],
            ])->orWhere('listings.vendor_id', '=', 0);
          });
      })
      ->when($title, function ($query) use ($listingIds) {
        return $query->whereIn('listings.id', $listingIds);
      })
      ->when($vendor, function ($query) use ($vendorIds) {
        return $query->whereIn('listings.id', $vendorIds);
      })
      ->when($category_id, function ($query) use ($category_listingIds) {
        return $query->whereIn('listings.id', $category_listingIds);
      })
      ->when($min_val && $max_val, function ($query) use ($priceIds) {
        return $query->whereIn('listings.id', $priceIds);
      })
      ->when($ratings, function ($query) use ($ratingIds) {
        return $query->whereIn('listings.id', $ratingIds);
      })
      ->when($amenitie, function ($query) use ($amenitieIds) {
        return $query->whereIn('listings.id', $amenitieIds);
      })
      ->when($country, function ($query) use ($countryIds) {
        return $query->whereIn('listings.id', $countryIds);
      })
      ->when($state, function ($query) use ($stateIds) {
        return $query->whereIn('listings.id', $stateIds);
      })
      ->when($city, function ($query) use ($cityIds) {
        return $query->whereIn('listings.id', $cityIds);
      })
      ->when($featured_contents, function ($query) use ($featured_contentsIds) {
        return $query->whereNotIn('listings.id', $featured_contentsIds);
      })
      ->when(count($locationIds) > 0, function ($query) use ($locationIds, $radius) {
        if (is_null($locationIds)) {
          return $query->whereRaw('1=0');
        }
        return $query->whereRaw("
            (6371000 * acos(
            cos(radians(?)) *
            cos(radians(listings.latitude)) *
            cos(radians(listings.longitude) - radians(?)) +
            sin(radians(?)) *
            sin(radians(listings.latitude))
            )) < ?
           ", [$locationIds['latitude'], $locationIds['longitude'], $locationIds['latitude'], $radius]);
      })
      ->select(
        'listings.*',
        'listing_contents.title',
        'listing_contents.slug',
        'listing_contents.summary',
        'listing_contents.category_id',
        'listing_contents.city_id',
        'listing_contents.state_id',
        'listing_contents.country_id',
        'listing_contents.description',
        'listing_contents.address',
        'listing_categories.name as category_name',
        'listing_categories.icon as icon',
      )
      ->orderBy($order_by_column, $order)
      ->get();

    $listingQuery = $listing_contents;

    if ($totalFeatured_content == 3) {
      $perPage = 9;
    } elseif ($totalFeatured_content == 2) {
      $perPage = 10;
    } elseif ($totalFeatured_content == 1) {
      $perPage = 11;
    } else {
      $perPage = 12;
    }


    if ($bs->google_map_api_key_status == 1 &&  is_array($lat_long) && array_key_exists('lat', $lat_long) && array_key_exists('lng', $lat_long)) {
      $listing_contents = $listing_contents->map(function ($item) use ($lat_long) {
        $item->distance = GeoSearch::getDistance($item->latitude, $item->longitude, $lat_long['lat'], $lat_long['lng']);
        return $item;
      })->filter(function ($item) use ($bs) {
        $item = floatval($item->distance) <= $bs->radius;
        return $item;
      });


      if ($request->filled('sort') && $request->input('sort') == 'distance-away') {
        $listing_contents = $listing_contents->sortByDesc('distance'); // Farthest first
      } else {
        $listing_contents = $listing_contents->sortBy('distance'); // Nearest first (default)
      }
      
      $page = $request->query('page');
      $offset = ($page - 1) * $perPage;
      $listingQuery = $listing_contents;

      $paginated = new LengthAwarePaginator(
        $listing_contents->slice($offset, $perPage)->values(),
        $listing_contents->count(),
        $perPage,
        $page,
        ['path' => request()->url(), 'query' => request()->query()]
      );
      $listing_contents =  $paginated;
    } else {
      $page = $request->query('page');
      $offset = ($page - 1) * $perPage;
      $listing_contents = $listing_contents->slice($offset, $perPage);
    }

    $information['amenitesByCategories'] = $amenitesByCategories ?? [];
    $information['listingQuery'] = $listingQuery;
    $information['listing_contents'] = $listing_contents;
    $information['featured_contents'] = $featured_contents;
    $information['perPage'] = $perPage;
    $information['listingbs'] = $bs;
    $information['amenitiesByCategories'] = $bs;


    if ($view == 2) {
      return view('frontend.listing.search-listing-list', $information)->render();
    } else {
      return view('frontend.listing.search-listing', $information)->render();
    }
  }

  public function moreCategories(Request $request)
  {
    $offset = $request->query('offset', 10);

    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();

    $categories = ListingCategory::where('language_id', $language->id)
      ->where('status', 1)
      ->orderBy('serial_number', 'asc')
      ->skip($offset)
      ->take(50)
      ->get();

    return response()->json([
      'categories' => $categories,
      'hasMore' => $categories->count() == 50
    ]);
  }

  public function homeCategories(Request $request)
  {
    $search = $request->input('search');
    $page = $request->input('page', 1);
    $pageSize = 10;

    $misc = new MiscellaneousController();
    $language = $misc->getLanguage();


    $query = ListingCategory::where('language_id', $language->id);

    if ($search) {
      $query->where('name', 'like', "%{$search}%")
        ->orWhere('slug', 'like', "%{$search}%");
    }

    // Add pagination
    $categories = $query->skip(($page - 1) * $pageSize)
      ->take($pageSize + 1)
      ->get(['slug', 'name']);

    // Check if there's more data
    $hasMore = count($categories) > $pageSize;
    $results = $hasMore ? $categories->slice(0, $pageSize) : $categories;


    return response()->json([
      'results' => $results,
      'more' => $hasMore
    ]);
  }

  public function details($slug, $id)
  {
    $misc = new MiscellaneousController();

    $vendorId = Listing::where('id', $id)->pluck('vendor_id')->first();

    $language = $misc->getLanguage();
    $information['bs'] = Basic::query()->select('google_recaptcha_status', 'facebook_login_status', 'google_login_status')->first();

    $listing = Listing::with(['listing_content' => function ($query) use ($language) {
      return $query->where('language_id', $language->id);
    },])
      ->when($vendorId && $vendorId != 0, function ($query) {
        $query->join('memberships', 'listings.vendor_id', '=', 'memberships.vendor_id')
          ->where([
            ['memberships.status', '=', 1],
            ['memberships.start_date', '<=', now()->format('Y-m-d')],
            ['memberships.expire_date', '>=', now()->format('Y-m-d')],
          ]);
      })
      ->where([
        ['listings.status', '=', '1'],
        ['listings.visibility', '=', '1']
      ])

      ->select('listings.*')
      ->where('listings.id', $id)
      ->firstOrFail();

    $vendor_id = $listing->vendor_id;

    $information['bgImg'] = $misc->getBreadcrumb();
    $information['listing'] = $listing;
    $information['listingImages'] = ListingImage::Where('listing_id', $id)->get();

    $listing_content = ListingContent::where('language_id', $language->id)->where('listing_id', $id)->first();
    $information['socialLinks'] = ListingSocialMedia::where('listing_id', $id)->get();

    if (is_null($listing_content)) {
      Session::flash('error', 'No Listing information found for ' . $language->name . ' language');
      return redirect()->route('index');
    }
    $information['language'] = $language;

    $listing_features = ListingFeature::join('listing_feature_contents', 'listing_features.id', '=', 'listing_feature_contents.listing_feature_id')
      ->where('listing_id', $id)
      ->where('listing_feature_contents.language_id', $language->id)->get();

    $information['listing_features'] = $listing_features;
    if ($vendorId == 0) {
      $information['vendor'] = Admin::first();
      $information['userName'] = 'admin';
    } else {
      $information['vendor'] = Vendor::Where('id', $vendor_id)->first();
      $information['userName'] = $information['vendor']->username;
      $information['vendorInfo'] = VendorInfo::Where('vendor_id', $vendor_id)
        ->where('language_id', $language->id)
        ->first();
    }


    $reviews = ListingReview::query()->where('listing_id', '=', $id)->orderByDesc('id')->get();

    $reviews->map(function ($review) {
      $review['user'] = $review->userInfo()->first();
    });

    $information['reviews'] = $reviews;
    $numOfReview = count($reviews);
    $information['numOfReview'] = $numOfReview;

    $information['info'] = Basic::select('google_recaptcha_status')->first();

    $product_contents = ListingProduct::with('galleries')
      ->join('listing_product_contents', 'listing_products.id', 'listing_product_contents.listing_product_id')
      ->where('listing_product_contents.language_id', $language->id)
      ->where('listing_products.listing_id', $id)
      ->where('listing_products.status', 1)
      ->select('listing_products.*', 'listing_product_contents.title',   'listing_product_contents.slug', 'listing_product_contents.content')
      ->paginate(9);
    $information['product_contents'] = $product_contents;

    $businessHours = BusinessHour::query()->where('listing_id', '=', $id)->orderBy('id')->get();
    $information['businessHours'] = $businessHours;

    $faqs = ListingFaq::where('listing_id', $id)
      ->where('language_id', $language->id)
      ->orderBy('serial_number', 'asc')
      ->get();
    $information['faqs'] = $faqs;

    return view('frontend.listing.listing-details', $information);
  }
  public function contact(Request $request)
  {
    // Define the validation rules
    $rules = [
      'name' => 'required',
      'email' => 'required|email',
      'phone' => 'required',
      'message' => 'required',
    ];

    // Fetch the Google reCAPTCHA status
    $info = Basic::select('google_recaptcha_status')->first();
    if ($info->google_recaptcha_status == 1) {
      $rules['g-recaptcha-response'] = 'required|captcha';
    }

    // Define custom validation messages
    $messages = [];
    if ($info->google_recaptcha_status == 1) {
      $messages['g-recaptcha-response.required'] = 'Please verify that you are not a robot.';
      $messages['g-recaptcha-response.captcha'] = 'Captcha error! Try again later or contact site admin.';
    }

    // Create a validator instance
    $validator = Validator::make($request->all(), $rules, $messages);

    // Check if validation fails
    if ($validator->fails()) {
      return redirect()->back()
        ->withErrors($validator) // This will include the validation error messages
        ->withInput();
    }

    $in = $request->all();
    $listing = ListingMessage::create($in);

    $mail_template = MailTemplate::where('mail_type', 'inquiry_about_listing')->first();



    $info = Basic::select('google_recaptcha_status')->first();
    if ($info->google_recaptcha_status == 1) {
      $rules['g-recaptcha-response'] = 'required|captcha';
    }

    $be = Basic::select('smtp_status', 'smtp_host', 'smtp_port', 'encryption', 'smtp_username', 'smtp_password', 'from_mail', 'from_name', 'to_mail', 'website_title')->firstOrFail();

    $misc = new MiscellaneousController();

    $language = $misc->getLanguage();

    $listing = Listing::with(['listing_content' => function ($query) use ($language) {
      return $query->where('language_id', $language->id);
    }])->where('id', $request->listing_id)->first();

    $listing_name = $listing->listing_content[0]->title;
    $slug = $listing->listing_content[0]->slug;
    $url = route('frontend.listing.details', ['slug' => $slug, 'id' => $listing->id]);


    if ($listing->vendor_id != 0) {
      $vendor = Vendor::where('id', $listing->vendor_id)->select('to_mail', 'username', 'email')->first();

      if (isset($vendor->to_mail)) {
        $send_email_address = $vendor->to_mail;
      } else {
        $send_email_address = $vendor->email;
      }
      $user_name = $vendor->username;
    } else {
      $send_email_address = $be->to_mail;
      $user_name = 'Admin';
    }

    if ($be->smtp_status == 1) {
      $subject = 'Inquiry about ' . $listing_name;

      $body = $mail_template->mail_body;
      $body = preg_replace("/{username}/", $user_name, $body);
      $body = preg_replace("/{listing_name}/", "<a href=" . $url . ">$listing_name</a>", $body);
      $body = preg_replace("/{enquirer_name}/", $request->name, $body);
      $body = preg_replace("/{enquirer_email}/", $request->email, $body);
      $body = preg_replace("/{enquirer_phone}/", $request->phone, $body);
      $body = preg_replace("/{enquirer_message}/", nl2br($request->message), $body);
      $body = preg_replace("/{website_title}/", $be->website_title, $body);

      // if smtp status == 1, then set some value for PHPMailer
      if ($be->smtp_status == 1) {
        try {
          $smtp = [
            'transport' => 'smtp',
            'host' => $be->smtp_host,
            'port' => $be->smtp_port,
            'encryption' => $be->encryption,
            'username' => $be->smtp_username,
            'password' => $be->smtp_password,
            'timeout' => null,
            'auth_mode' => null,
          ];
          Config::set('mail.mailers.smtp', $smtp);
        } catch (\Exception $e) {
          Session::flash('error', $e->getMessage());
          return back();
        }
      }
      try {
        $data = [
          'to' => $send_email_address,
          'subject' => $subject,
          'body' => $body,
        ];
        if ($be->smtp_status == 1) {
          Mail::send([], [], function (Message $message) use ($data, $be) {
            $fromMail = $be->from_mail;
            $fromName = $be->from_name;
            $message->to($data['to'])
              ->subject($data['subject'])
              ->from($fromMail, $fromName)
              ->html($data['body'], 'text/html');
          });
        }

        Session::flash('success', __('Message sent successfully') . '!');
        return back();
      } catch (Exception $e) {
        Session::flash('error', 'Something went wrong.');
        return back();
      }
    }
  }
  public function productContact(Request $request)
  {
    $mail_template = MailTemplate::where('mail_type', 'inquiry_about_product')->first();

    $rule = [
      'name' => 'required',
      'email' => 'required|email',
      'message' => 'required',
    ];

    $info = Basic::select('google_recaptcha_status')->first();
    if ($info->google_recaptcha_status == 1) {
      $rules['g-recaptcha-response'] = 'required|captcha';
    }

    // Define custom validation messages
    $messages = [];
    if ($info->google_recaptcha_status == 1) {
      $messages['g-recaptcha-response.required'] = 'Please verify that you are not a robot.';
      $messages['g-recaptcha-response.captcha'] = 'Captcha error! Try again later or contact site admin.';
    }

    // Create a validator instance
    $validator = Validator::make($request->all(), $rules, $messages);
    if ($validator->fails()) {
      return response()->json(['errors' => $validator->getMessageBag()->toArray()], 400);
    }

    $be = Basic::select('smtp_status', 'smtp_host', 'smtp_port', 'encryption', 'smtp_username', 'smtp_password', 'from_mail', 'from_name', 'to_mail', 'website_title')->firstOrFail();

    $misc = new MiscellaneousController();

    $language = $misc->getLanguage();

    $product = ListingProduct::with(['listing_product_content' => function ($query) use ($language) {
      return $query->where('language_id', $language->id);
    }])->where('id', $request->product_id)->first();

    $listing = Listing::with(['listing_content' => function ($query) use ($language) {
      return $query->where('language_id', $language->id);
    }])->where('id', $product->listing_id)->first();

    $listing_name = $listing->listing_content[0]->title;
    $slug = $listing->listing_content[0]->slug;
    $url = route('frontend.listing.details', ['slug' => $slug, 'id' => $listing->id]);

    $product_name = $product->listing_product_content->title;

    $in = $request->all();
    $message = ProductMessage::create($in);

    if ($message->vendor_id != 0) {
      $vendor = Vendor::where('id', $message->vendor_id)->select('to_mail', 'username', 'email')->first();

      if (isset($vendor->to_mail)) {
        $send_email_address = $vendor->to_mail;
      } else {
        $send_email_address = $vendor->email;
      }
      $user_name = $vendor->username;
    } else {
      $send_email_address = $be->to_mail;
      $user_name = 'Admin';
    }


    if ($be->smtp_status == 1) {
      $subject = 'Inquiry about ' . $product_name;

      $body = $mail_template->mail_body;
      $body = preg_replace("/{username}/", $user_name, $body);
      $body = preg_replace("/{listing_name}/", "<a href=" . $url . ">$listing_name</a>", $body);
      $body = preg_replace("/{product_name}/", $product_name, $body);
      $body = preg_replace("/{enquirer_name}/", $request->name, $body);
      $body = preg_replace("/{enquirer_email}/", $request->email, $body);
      $body = preg_replace("/{enquirer_message}/", nl2br($request->message), $body);
      $body = preg_replace("/{website_title}/", $be->website_title, $body);

      // if smtp status == 1, then set some value for PHPMailer
      if ($be->smtp_status == 1) {
        try {
          $smtp = [
            'transport' => 'smtp',
            'host' => $be->smtp_host,
            'port' => $be->smtp_port,
            'encryption' => $be->encryption,
            'username' => $be->smtp_username,
            'password' => $be->smtp_password,
            'timeout' => null,
            'auth_mode' => null,
          ];
          Config::set('mail.mailers.smtp', $smtp);
        } catch (\Exception $e) {
          Session::flash('error', $e->getMessage());
          return back();
        }
      }
      try {
        $data = [
          'to' => $send_email_address,
          'subject' => $subject,
          'body' => $body,
        ];
        if ($be->smtp_status == 1) {
          Mail::send([], [], function (Message $message) use ($data, $be) {
            $fromMail = $be->from_mail;
            $fromName = $be->from_name;
            $message->to($data['to'])
              ->subject($data['subject'])
              ->from($fromMail, $fromName)
              ->html($data['body'], 'text/html');
          });
        }

        Session::flash('success', __('Message sent successfully') . '!');
        return response()->json(['message' => 'Message sent successfully'], 200);
      } catch (Exception $e) {
        Session::flash('error', 'Something went wrong.');
        return response()->json(['message' => 'Something went wrong.'], 400);
      }
    }
  }
  public function storeReview(Request $request, $id)
  {

    $rule = ['rating' => 'required'];
    $validator = Validator::make($request->all(), $rule);

    if ($validator->fails()) {
      return redirect()->back()
        ->with('error', 'The rating field is required for product review.')
        ->withInput();
    }

    $user = Auth::guard('web')->user();

    if ($user) {
      ListingReview::updateOrCreate(
        ['user_id' => $user->id, 'listing_id' => $id],
        ['review' => $request->review, 'rating' => $request->rating]
      );

      // now, get the average rating of this product
      $reviews = ListingReview::where('listing_id', $id)->get();

      $totalRating = 0;

      foreach ($reviews as $review) {
        $totalRating += $review->rating;
      }

      $numOfReview = count($reviews);

      $averageRating = $totalRating / $numOfReview;

      // finally, store the average rating of this Listing
      Listing::find($id)->update(['average_rating' => $averageRating]);

      Session::flash('success', __('Your review submitted successfully') . '.');
    } else {
      Session::flash('error', 'You have to Login First!');
    }
    return redirect()->back();
  }
  public function store_visitor(Request $request)
  {
    $request->validate([
      'listing_id'
    ]);
    $ipAddress = \Request::ip();
    $check = Visitor::where([['listing_id', $request->listing_id], ['ip_address', $ipAddress], ['date', Carbon::now()->format('y-m-d')]])->first();
    $listing = Listing::where('id', $request->listing_id)->first();
    if ($listing) {
      if (!$check) {
        $visitor = new Visitor();
        $visitor->listing_id = $request->listing_id;
        $visitor->ip_address = $ipAddress;
        $visitor->vendor_id = $listing->vendor_id;
        $visitor->date = Carbon::now()->format('y-m-d');
        $visitor->save();
      }
    }
  }
}