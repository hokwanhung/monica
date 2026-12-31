@if (auth()->check())
  @include('partials.ai-assistant-workspace', ['aiLayout' => 'overlay'])
@endif
