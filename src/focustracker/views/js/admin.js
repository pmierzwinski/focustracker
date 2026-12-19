/**
 * campaign form (AdminFocusTrackerCampaignsController): shows only the fields that make sense for the current choices.
 * added by FocusTracker::hookActionAdminControllerSetMedia() with addJS().
 * the legacy admin always loads jQuery, so it's used here (front.js doesn't need it).
 * fields are found by 'form_group_class' set in the controller's renderForm().
 */
$(function () {
  function toggleFields() {
    $('.focustracker-category-ids').toggle($('input[name="pages_category"]').is(':checked'));
    $('.focustracker-product-ids').toggle($('input[name="pages_product"]').is(':checked'));
    $('.focustracker-discount').toggle($('input[name="subscribe_enabled"]:checked').val() === '1');
  }

  $(document).on('change', 'input[name^="pages_"], input[name="subscribe_enabled"]', toggleFields);
  toggleFields();
});
