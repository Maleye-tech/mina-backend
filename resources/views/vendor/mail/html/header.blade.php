@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if (file_exists(public_path('images/logo-mina.svg')))
<img src="{{ asset('images/logo-mina.svg') }}" class="logo" alt="Mina" style="max-height: 48px;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
