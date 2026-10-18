@props(['url'])
@php($base = rtrim(config('app.url'), '/'))
<tr>
<td class="header" align="center">
<table class="inner-body brand-band" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brand-logo" bgcolor="#111113">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ $base }}/images/brand/kabelota-mail-putih.png" class="logo" width="160" height="35" alt="Kabelota"></a>
</td>
</tr>
<tr>
<td class="brand-stripe" bgcolor="#F5B800"><img src="{{ $base }}/images/brand/mail-stripe.png" class="stripe" width="600" height="8" alt=""></td>
</tr>
</table>
</td>
</tr>
