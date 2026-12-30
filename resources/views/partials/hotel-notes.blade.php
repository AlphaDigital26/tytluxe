{{-- TripJack rate notes as labelled lists. $sections from App\Support\TripJackNotes::sections(). --}}
@foreach($sections as $section)
  <div class="tyt-note" style="margin:10px 0 0;">
    @if($section['label'])<p style="margin:0; font-weight:600; color:rgba(255,255,255,0.85);">{{ $section['label'] }}</p>@endif
    @if(count($section['items']) === 1)
      <p style="margin:2px 0 0;">{{ $section['items'][0] }}</p>
    @else
      <ul style="margin:2px 0 0; padding-left:18px; list-style:disc;">
        @foreach($section['items'] as $item)<li style="display:list-item; list-style:disc; margin:2px 0;">{{ $item }}</li>@endforeach
      </ul>
    @endif
  </div>
@endforeach
