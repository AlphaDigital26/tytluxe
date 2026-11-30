<!-- Cancellation Policy Modal -->
<div id="tytCancellationModalBackdrop" class="tyt-cancellation-modal-backdrop" aria-hidden="true">
  <div class="tyt-cancellation-modal-card" role="dialog" aria-labelledby="tytCancelModalTitle">
    
    <!-- Modal Header -->
    <div class="tyt-cancellation-modal-header">
      <div>
        <h2 id="tytCancelModalTitle" class="tyt-cancellation-modal-title">Room with Cancellation Policy</h2>
        <div id="tytCancelModalSubtitle" class="tyt-cancellation-modal-sub"></div>
      </div>
      <button type="button" class="tyt-cancellation-modal-close" id="tytCancelModalCloseBtn" aria-label="Close cancellation policy modal">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <line x1="18" y1="6" x2="6" y2="18"></line>
          <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
      </button>
    </div>

    <!-- Highlights Section -->
    <div class="tyt-cancellation-policy-head">Cancellation Policy :</div>
    <div class="tyt-cancellation-policy-bullets" id="tytCancelPolicyBullets">
      <!-- Injected via JavaScript -->
    </div>

    <!-- Visual Timeline Bar -->
    <div class="tyt-cancellation-timeline-wrap" id="tytCancelTimelineWrap">
      <div class="tyt-cancellation-bar-container" id="tytCancelBarContainer">
        <!-- Injected via JavaScript -->
      </div>
      <div class="tyt-cancellation-timeline-ticks" id="tytCancelTimelineTicks">
        <!-- Injected via JavaScript -->
      </div>
    </div>

    <!-- Explanatory Bullet -->
    <div class="tyt-cancellation-expl-note" id="tytCancelExplNote">
      <!-- Injected via JavaScript -->
    </div>

    <!-- Table Section -->
    <div class="tyt-cancellation-table-heading" id="tytCancelTableHeading">Cancellation post that will be subject to a fees as follows</div>
    <div class="tyt-cancellation-table-card">
      <div style="overflow-x: auto;">
        <table class="tyt-cancellation-table">
          <thead>
            <tr>
              <th>Cancellation On or After</th>
              <th>Cancellation On or Before</th>
              <th style="text-align: right;">Cancellation Charges/Comments</th>
            </tr>
          </thead>
          <tbody id="tytCancelTableBody">
            <!-- Injected via JavaScript -->
          </tbody>
        </table>
      </div>
      <div class="tyt-cancellation-table-notes">
        <div>• A management fee of ₹{{ number_format(\App\Services\HotelPricingService::MANAGEMENT_FEE) }} + GST applies to each booking. The ₹{{ number_format(\App\Services\HotelPricingService::MANAGEMENT_FEE) }} management fee is non-refundable; on a free cancellation you get back everything else you paid, including its GST.</div>
        <div>• No Show will attract full cancellation charge unless otherwise specified.</div>
        <div>• Early check out will attract full cancellation charge unless otherwise specified.</div>
      </div>
    </div>

  </div>
</div>

@pageStyle('partials/cancellation-modal')

<script>
  // Server values for this modal's script (assets/js/partials/cancellation-modal.js).
  window.cancellationModal = {{ Js::from(['managementFee' => \App\Services\HotelPricingService::MANAGEMENT_FEE]) }};
</script>
@pageScript('partials/cancellation-modal')
