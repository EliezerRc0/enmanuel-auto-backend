<x-mail::message>
# Nueva solicitud de cita

Un cliente pidió una cita desde la web. El horario queda reservado mientras la confirmas o la cancelas.

<table class="panel" width="100%" cellpadding="8" cellspacing="0" role="presentation">
@foreach ($details as $label => $value)
<tr><td valign="top" width="30%"><strong>{{ $label }}</strong></td><td valign="top">{{ $value }}</td></tr>
@endforeach
</table>

@if ($url)
<x-mail::button :url="$url">
Revisar la cita
</x-mail::button>
@endif

</x-mail::message>
