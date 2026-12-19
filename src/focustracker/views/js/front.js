/**
 * exit-intent popup. loaded by FocusTracker::hookActionFrontControllerSetMedia() only on pages with a campaign.
 *
 * data from php arrives in all three ways the module shows:
 *   1. window.focustracker  - Media::addJsDef() in php, printed before this script (global settings of the page)
 *   2. data-* attributes    - on the banner button from product_banner.tpl (data of one element)
 *   3. fetch() to track.php - js asks php after the page loaded (json answer)
 *
 * plain javascript, no jQuery: the front theme of 1.7 ships jQuery, but nothing here needs it.
 */
(function () {
  'use strict';

  function init() {
    var popup = document.getElementById('focustracker-popup');
    // no popup html = php decided there's nothing to show on this page
    if (!popup) {
      return;
    }

    // way 1: window.focustracker, not bare focustracker - if it's missing we get undefined, not a ReferenceError
    var config = window.focustracker || {};
    var breakMinutes = parseInt(config.breakMinutes, 10) || 0;
    var breakCookie = (config.breakCookie || 'focustracker_break') + '=1';
    var shownAutomatically = false;

    function isOnBreak() {
      return document.cookie.split(/;\s*/).indexOf(breakCookie) !== -1;
    }

    // way 3: fetch() to the ajax front controller. "Accept: application/json" makes presta treat it as ajax,
    // "action" picks displayAjax<Action>() in controllers/front/track.php
    function track(action, campaignId) {
      if (!config.trackUrl || !window.fetch) {
        return;
      }
      var body = new URLSearchParams({ action: action, id_campaign: campaignId, token: config.token || '' });
      fetch(config.trackUrl, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        body: body,
        credentials: 'same-origin'
      }).catch(function () {
        // stats are not worth bothering the visitor with an error
      });
    }

    function open() {
      popup.hidden = false;
      document.documentElement.classList.add('focustracker-open');
      track('view', popup.dataset.campaignId);
    }

    function close() {
      if (popup.hidden) {
        return;
      }
      popup.hidden = true;
      document.documentElement.classList.remove('focustracker-open');
      track('close', popup.dataset.campaignId);
      if (breakMinutes > 0) {
        // a plain browser cookie: only js needs it (php keeps sending the popup html)
        document.cookie = breakCookie + '; max-age=' + breakMinutes * 60 + '; path=/; SameSite=Lax';
      }
    }

    // cursor left the window through the top edge (towards tabs / address bar / close button)
    document.addEventListener('mouseout', function (event) {
      if (!event.relatedTarget && event.clientY <= 0 && !shownAutomatically && !isOnBreak()) {
        shownAutomatically = true;
        open();
      }
    });

    // way 2: data-* attributes. the banner button carries its own data, no global variable needed.
    // a click is the visitor's own decision, so it opens the popup even during the break.
    document.addEventListener('click', function (event) {
      var button = event.target.closest('[data-focustracker-open]');
      if (button && button.dataset.campaignId === popup.dataset.campaignId) {
        open();
      }
    });

    popup.addEventListener('click', function (event) {
      if (event.target.closest('[data-focustracker-close]')) {
        close();
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        close();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
