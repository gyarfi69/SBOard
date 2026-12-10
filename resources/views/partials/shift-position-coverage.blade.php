@foreach($positionCoverage as $segment)
    @php $matches = collect($segment['matches'])->filter(fn ($match) => !isset($positionQualifications) || in_array($match['qualification'], $positionQualifications, true)); @endphp
    @if($matches->isNotEmpty())
        <dl class="position-coverage">
            @if($segment['time'])<div><dt>Idősáv</dt><dd>{{ $segment['time'] }}</dd></div>@endif
            @foreach($matches as $match)
                @php $missing = $match['needed'] - count($match['people']); @endphp
                <div>
                    <dt>{{ $match['label'] }}</dt>
                    <dd>
                        @if($match['people']){{ $positionNames($match['people']) }}@endif
                        @if($missing)<span class="critical">{{ $missing }} üres hely</span>@endif
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif
@endforeach
