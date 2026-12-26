@extends('layouts.skeleton')

@section('content')

<div class="settings">

  <div class="breadcrumb">
    <div class="{{ auth()->user()->getFluidLayout() }}">
      <div class="row">
        <div class="col-12">
          <ul class="horizontal">
            <li>
              <a href="{{ route('dashboard.index') }}">{{ trans('app.breadcrumb_dashboard') }}</a>
            </li>
            <li>
              <a href="{{ route('settings.index') }}">{{ trans('app.breadcrumb_settings') }}</a>
            </li>
            <li>
              {{ trans('settings.ai_assistant_title') }}
            </li>
          </ul>
        </div>
      </div>
    </div>
  </div>

  <div class="{{ auth()->user()->getFluidLayout() }}">
    <div class="row">

      @include('settings._sidebar')

      <div class="col-12 col-md-9">
        <div class="br3 ba b--gray-monica bg-white mb4">
          <div class="pa3 bb b--gray-monica">
            @include('partials.errors')

            @if (session('status'))
              <div class="alert alert-success">
                {{ session('status') }}
              </div>
            @endif

            <h3>{{ trans('settings.ai_assistant_title') }}</h3>
            <p>{{ trans('settings.ai_assistant_help') }}</p>

            <form method="POST" action="{{ route('settings.ai.key') }}">
              @csrf

              <div class="form-group">
                <label for="gemini_api_key" class="mb2 b">{{ trans('settings.ai_assistant_key') }}</label>
                <input type="password" class="form-control" name="gemini_api_key" id="gemini_api_key" value="" autocomplete="new-password" placeholder="{{ $hasStoredKey || $configured ? trans('settings.ai_assistant_key_saved') : trans('settings.ai_assistant_key_placeholder') }}">
                <small class="form-text text-muted">{{ trans('settings.ai_assistant_key_help') }}</small>
              </div>

              @if ($hasStoredKey)
                <div class="form-group">
                  <label>
                    <input type="checkbox" name="clear_gemini_api_key" value="1">
                    {{ trans('settings.ai_assistant_key_clear') }}
                  </label>
                </div>
              @endif

              <button type="submit" class="btn">{{ trans('settings.ai_assistant_save') }}</button>
            </form>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

@endsection
