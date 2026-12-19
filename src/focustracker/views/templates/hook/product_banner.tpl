{**
 * small banner on the product page. rendered by FocusTracker::renderWidget() (a widget, not a hook method).
 * the button opens the popup; front.js reads data-* attributes from it (php -> js, way 2 of 3).
 * the html is cached by smarty, so it must not contain anything personal (it's the same for every visitor).
 *}
<div class="focustracker-banner">
  <button type="button" class="focustracker-banner__button"
          data-focustracker-open
          data-campaign-id="{$focustrackerBanner.campaignId|intval}">
    {l s='Get %d%% off your first order' sprintf=[$focustrackerBanner.discountPercent] mod='focustracker'}
  </button>
</div>
