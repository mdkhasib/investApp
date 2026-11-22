@extends('admin.layout')
@section('title', 'Log in')
@section('content')
<div class="card" style="max-width:380px;margin:60px auto">
  <div style="text-align:center"><img src="{{ asset('images/logo.svg') }}" width="64" height="64" alt="" style="border-radius:16px"></div><h1 style="text-align:center">Admin log in</h1>
  <form method="post" action="{{ route('admin.login') }}">
    @csrf
    <label>Phone</label><input name="phone" value="{{ old('phone') }}" autofocus>
    <label>Password</label><input type="password" name="password">
    <p><button class="btn">Log in</button></p>
  </form>
</div>
@endsection
