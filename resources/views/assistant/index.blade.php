@extends('layouts.skeleton')

@section('title', trans('app.ai_assistant'))

@section('content')
@endsection

@section('after-app')
  @include('partials.ai-assistant-workspace', ['aiLayout' => 'page'])
@endsection
