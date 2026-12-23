{{--
  One layout for the legal pages (Terms, Cancellation & Refund, Privacy):
  banner, boxed "Topics" list, dark section bars with a "Top" link.

  $title, $updated, $headline (text), $lead (trusted HTML), $active ('terms'|'cancellation'|'privacy'),
  $sections: [[anchor, heading, items], ...]. Items, in order:
    'text'                  → a bullet (trusted HTML, written in the page)
    ['Sub-heading', [...]]  → a sub-heading with its own bullets
    ['html' => '...']       → a block of trusted HTML (e.g. a table)
  A "Contact Us" section is added at the end.
--}}
@php
  $policies = [
    'terms' => [route('terms'), 'Terms & Conditions'],
    'cancellation' => [route('cancellation'), 'Cancellation & Refund Policy'],
    'privacy' => [route('privacy'), 'Privacy Policy'],
  ];

  // Consecutive bullets share one list; sub-headings and HTML blocks stand alone.
  $blocksFor = function (array $items) {
      $blocks = [];
      foreach ($items as $item) {
          if (is_string($item)) {
              $last = array_key_last($blocks);
              if ($last !== null && $blocks[$last]['type'] === 'list') {
                  $blocks[$last]['items'][] = $item;
              } else {
                  $blocks[] = ['type' => 'list', 'items' => [$item]];
              }
          } elseif (isset($item['html'])) {
              $blocks[] = ['type' => 'html', 'html' => $item['html']];
          } else {
              $blocks[] = ['type' => 'sub', 'title' => $item[0], 'items' => $item[1]];
          }
      }

      return $blocks;
  };
@endphp

<section class="legal-banner">
  <img src="{{ asset('assets/images/stock/photo-1476514525535-07fb3b4ae5f1-1600.webp') }}" alt="" fetchpriority="high">
  <div class="legal-banner-inner">
    <nav class="legal-crumbs" aria-label="Breadcrumb">
      <a href="{{ route('home') }}">Home</a> <span aria-hidden="true">›</span> <span>Legal</span> <span aria-hidden="true">›</span> <span>{{ $title }}</span>
    </nav>
    <h1>{{ $title }}</h1>
    <p class="legal-updated">Last updated: {{ $updated }}</p>
  </div>
</section>

<div class="legal-page" id="top">
  <div class="legal-grid">
    <aside class="legal-side">
      <details class="legal-topics" open>
        <summary>Topics</summary>
        <nav aria-label="Topics">
          @foreach ($sections as $i => [$id, $heading])
            <a href="#{{ $id }}" data-topic="{{ $id }}">{{ $i + 1 }}. {{ $heading }}</a>
          @endforeach
          <a href="#contact" data-topic="contact">{{ count($sections) + 1 }}. Contact Us</a>
        </nav>
      </details>
      <div class="legal-other">
        <p>Other policies</p>
        @foreach ($policies as $key => [$url, $label])
          @continue($key === $active)
          <a href="{{ $url }}">{{ $label }}</a>
        @endforeach
      </div>
    </aside>

    <article class="legal-doc">
      <p class="legal-headline">{{ $headline }}</p>
      <p class="legal-lead">{!! $lead !!}</p>

      @foreach ($sections as $i => [$id, $heading, $items])
        <section class="legal-section" id="{{ $id }}">
          <h2>{{ $i + 1 }}. {{ $heading }}</h2>
          @foreach ($blocksFor($items) as $block)
            @if ($block['type'] === 'list')
              <ul class="legal-list">
                @foreach ($block['items'] as $point)
                  <li>{!! $point !!}</li>
                @endforeach
              </ul>
            @elseif ($block['type'] === 'sub')
              <h3>{{ $block['title'] }}</h3>
              <ul class="legal-list">
                @foreach ($block['items'] as $point)
                  <li>{!! $point !!}</li>
                @endforeach
              </ul>
            @else
              <div class="legal-block">{!! $block['html'] !!}</div>
            @endif
          @endforeach
          <a href="#top" class="legal-top">↑ Top</a>
        </section>
      @endforeach

      <section class="legal-section" id="contact">
        <h2>{{ count($sections) + 1 }}. Contact Us</h2>
        <ul class="legal-list">
          <li>{{ $contactIntro ?? 'For any questions about this policy, please contact:' }}</li>
        </ul>
        <address class="legal-address">
          <strong>{{ $company['legal_name'] }}</strong><br>
          {{ $company['address'] }}<br>
          Email: <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a><br>
          Phone / WhatsApp: <a href="tel:{{ $company['phone_tel'] }}">{{ $company['phone'] }}</a><br>
          GSTIN: {{ $company['gstin'] }}
        </address>
        <div class="legal-ready">
          <div class="legal-ready-text">
            <strong>Ready to book?</strong>
            <span>Secure online payment and instant confirmation.</span>
          </div>
          <div class="legal-ready-actions">
            <a href="{{ route('hotels') }}" class="legal-btn legal-btn-solid">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21V7l9-4 9 4v14M9 21v-5h6v5M8 10h.01M12 10h.01M16 10h.01"/></svg>
              Book Hotels
            </a>
            <a href="{{ route('flights') }}" class="legal-btn legal-btn-solid">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 13.5 3 11l1.5-1.5 8 1L17 6c1-1 3-1.5 3.5-1S20 7 19 8l-4.5 4.5 1 8L14 22l-2.5-7.5L8 18v2.5L6.5 22 5 18l-3-1.5L3.5 15H6z"/></svg>
              Book Flights
            </a>
            <a href="{{ route('contact') }}" class="legal-btn legal-btn-outline">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.6-5.2A8.5 8.5 0 1 1 21 12z"/></svg>
              Contact Us
            </a>
          </div>
        </div>
        <a href="#top" class="legal-top">↑ Top</a>
      </section>
    </article>
  </div>
</div>

<script>
  (function () {
    var topics = document.querySelector('.legal-topics');
    if (window.matchMedia('(max-width: 900px)').matches) topics.open = false;
    // Highlight the topic being read.
    var links = {};
    topics.querySelectorAll('[data-topic]').forEach(function (a) { links[a.dataset.topic] = a; });
    if (!('IntersectionObserver' in window)) return;
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (!e.isIntersecting) return;
        Object.keys(links).forEach(function (id) { links[id].classList.toggle('is-active', id === e.target.id); });
      });
    }, { rootMargin: '-130px 0px -65% 0px' });
    document.querySelectorAll('.legal-section').forEach(function (s) { observer.observe(s); });
  })();
</script>
