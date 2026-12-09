@if($values)
    <dl class="time-codes">
        @foreach($codes as $code => $label)
            @isset($values[$code])
                <dt>{{ $label }}</dt><dd>{{ $format($values[$code]) }}</dd>
            @endisset
        @endforeach
    </dl>
@else
    <span class="muted">–</span>
@endif
