{* Rendered by hookDisplayBeforeBodyClosingTag(). Behaviour: views/js/front.js, styles: views/css/front.css *}
<div id="focustracker-popup" class="focustracker" hidden>
  <div class="focustracker__overlay" data-focustracker-close></div>
  <div class="focustracker__dialog" role="dialog" aria-modal="true" style="{$focustracker.style}">
    <button type="button" class="focustracker__close" data-focustracker-close aria-label="{l s='Close' mod='focustracker'}">&times;</button>
    <div class="focustracker__content">
      {* HTML set by the admin (validated with Validate::isCleanHtml on save) *}
      {$focustracker.text nofilter}
    </div>
  </div>
</div>
