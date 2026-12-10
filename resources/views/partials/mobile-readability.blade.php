{{--
  Phone readability (from the mobile check, 29 Oct 2026). Phones only: the
  computer layout is untouched. Loaded after every page's own styles, and
  marked !important because some pages add their styles inside the body.
    1. Labels and captions that were 9–10px are at least 11px.
    2. Buttons and links that were under ~30px get a comfortable tap area.
--}}
{{-- Inlined (under 2 KB): one less render-blocking request on every page. --}}
<style>{!! @file_get_contents(public_path('assets/css/partials/mobile-readability.css')) !!}</style>
