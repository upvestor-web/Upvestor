@extends('frontend.layout')

@section('pageHeading')
  {{ !empty($pageHeading) ? $pageHeading->login_page_title : __('Login') }}
@endsection
@section('metaKeywords')
  @if (!empty($seoInfo))
    {{ $seoInfo->meta_keyword_login }}
  @endif
@endsection

@section('metaDescription')
  @if (!empty($seoInfo))
    {{ $seoInfo->meta_description_login }}
  @endif
@endsection

@section('content')
  @includeIf('frontend.partials.breadcrumb', [
      'breadcrumb' => $bgImg->breadcrumb,
      'title' => !empty($pageHeading) ? $pageHeading->login_page_title : __('Login'),
  ])
  <!-- Authentication-area start -->
  <div class="authentication-area ptb-100">
    <div class="container">

      <div class="auth-form border radius-md">

        <div class="form-group overflow-hidden mb-3">
          <div class="row justify-content-between">
              
              

           <div class="social-grid"> @if ($bs->google_login_status == 1)
    <a href="{{ route('user.login.google') }}"
       class="btn-google text-center {{ $bs->facebook_login_status == 0 ? 'w-100' : 'w-50' }}">
        <span class="g-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 48 48">
                <path d="M44.5 20H24v8.5h11.8C34.8 33.9 30.1 38 24 38c-7.7 0-14-6.3-14-14s6.3-14 14-14c3.6 0 6.9 1.4 9.4 3.6l6-6C35.4 4.1 29.9 2 24 2 11.8 2 2 11.8 2 24s9.8 22 22 22c11.3 0 21-8.2 21-22 0-1.3-.1-2.7-.5-4z" fill="#FFC107"/>
                <path d="M6.3 14.7l7 5.1C14.9 16.3 19.1 13.9 24 13.9c3.6 0 6.9 1.4 9.4 3.6l6-6C35.4 4.1 29.9 2 24 2 15 2 7.5 7.2 6.3 14.7z" fill="#FF3D00"/>
                <path d="M24 46c6 0 11.4-2.2 15.3-5.8l-7.1-5.8C30 36.8 27.2 38 24 38c-6 0-10.9-4.1-12.6-9.6l-7.1 5.5C7.5 40.8 15 46 24 46z" fill="#4CAF50"/>
                <path d="M45 24c0-1.3-.1-2.7-.5-4H24v8.5h11.8c-.7 3.3-2.8 6.1-5.6 7.9l7.1 5.8C41.9 38.6 45 31.9 45 24z" fill="#1976D2"/>
            </svg>
        </span>
        <span class="g-text">{{ __('Continue with Google') }}</span>
    </a>
@endif


            @if ($bs->google_login_status == 1)
              <a class="text-center {{ $bs->facebook_login_status == 0 ? 'w-100' : 'w-50' }}  pt-2 py-2 bg-google"
                href="{{ route('user.login.google') }}"> <i class="fas fa-google"></i>
                {{ __('Login with Google') }}</a>
            @endif
            </div>
          </div>
        </div>

        @if (Session::has('success'))
          <div class="alert alert-success">{{ __(Session::get('success')) }}</div>
        @endif
        @if (Session::has('error'))
          <div class="alert alert-danger">{{ __(Session::get('error')) }}</div>
        @endif
        <form action="{{ route('user.login_submit') }}" method="POST">
          @csrf
          <div class="title">
            <h4 class="mb-20">{{ __('Login') }}</h4>
          </div>
          <div class="form-group mb-30">
            <input type="text" class="form-control" value="{{ old('username') }}" name="username" placeholder="{{ __('Username') }}" required>
            @error('username')
              <p class="text-danger mt-2">{{ $message }}</p>
            @enderror
          </div>

          <div class="form-group mb-30">
            <input type="password" class="form-control" value="{{ old('password') }}" name="password" placeholder="{{ __('Password') }}" required>
            @error('password')
              <p class="text-danger mt-2">{{ $message }}</p>
            @enderror
          </div>

          @if ($bs->google_recaptcha_status == 1)
            <div class="form-group mb-30">
              {!! NoCaptcha::renderJs() !!}
              {!! NoCaptcha::display() !!}

              @error('g-recaptcha-response')
                <p class="mt-1 text-danger">{{ $message }}</p>
              @enderror
            </div>
          @endif

          <div class="row align-items-center mb-20">
            <div class="col-4 col-xs-12">
              <div class="link">
                <a href="{{ route('user.forget_password') }}">{{ __('Forgot password') . '?' }}</a>
              </div>
            </div>
            <div class="col-8 col-xs-12">
              <div class="link go-signup">
                {{ __("don't have an account") . '?' }} <a href="{{ route('user.signup') }}">{{ __('Click Here') }}</a>
                {{ __('to Signup') }}
              </div>
            </div>
          </div>
          <button type="submit" class="btn btn-lg btn-primary radius-md w-100"> {{ __('Login') }} </button>
        </form>
      </div>
    </div>
  </div>
  <!-- Authentication-area end -->
@endsection
