{**
 * the popup. rendered by FocusTracker::hookDisplayBeforeBodyClosingTag(), opened by views/js/front.js.
 *
 * smarty on the front of 1.7 escapes every {$variable} automatically (< becomes &lt;).
 * nofilter turns it off - only for html we trust: the content is checked with Validate::isCleanHtml on save.
 * {l s='...' mod='focustracker'} is a translatable string (International > Translations > module translations).
 * a theme can override this file: themes/<theme>/modules/focustracker/views/templates/hook/popup.tpl
 *}
{assign var=campaign value=$focustracker.campaign}
<div id="focustracker-popup" class="focustracker" data-campaign-id="{$campaign->id|intval}" hidden>
  <div class="focustracker__overlay" data-focustracker-close></div>
  <div class="focustracker__dialog" role="dialog" aria-modal="true" aria-labelledby="focustracker-title" style="{$focustracker.style}">
    <button type="button" class="focustracker__close" data-focustracker-close aria-label="{l s='Close' mod='focustracker'}">&times;</button>
    <div class="focustracker__content">
      {if $campaign->title}
        <p id="focustracker-title" class="focustracker__title">{$campaign->title}</p>
      {/if}
      {$campaign->content nofilter}

      {if $campaign->subscribe_enabled}
        {* a normal form: works without js. controllers/front/subscribe.php handles it and redirects back *}
        <form class="focustracker__form" method="post" action="{$focustracker.subscribeUrl}">
          <input type="hidden" name="token" value="{$static_token}">
          <input type="hidden" name="id_campaign" value="{$campaign->id|intval}">
          <label class="focustracker__label" for="focustracker-email">
            {if $campaign->discount_percent}
              {l s='Leave your email and get %d%% off' sprintf=[$campaign->discount_percent] mod='focustracker'}
            {else}
              {l s='Leave your email' mod='focustracker'}
            {/if}
          </label>
          <span class="focustracker__row">
            <input id="focustracker-email" class="focustracker__input" type="email" name="email" required placeholder="you@example.com">
            <button type="submit" class="focustracker__submit">{l s='Send' mod='focustracker'}</button>
          </span>
        </form>
      {/if}

      {*
       * firing a hook, way 2 of 2: {hook h='...'} in a template - typical for "display" hooks.
       * every module registered to displayFocusTrackerPopupFooter can add html here; params go to its hook method.
       * way 1 is Hook::exec() in php - see FocusTracker::subscribe().
       *}
      {hook h='displayFocusTrackerPopupFooter' campaign=$campaign}
    </div>
  </div>
</div>
