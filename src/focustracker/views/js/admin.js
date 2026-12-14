/**
 * Module configuration page: shows only the fields that make sense for the current choices.
 * Targets the form groups by the 'form_group_class' set in focustracker.php::renderForm().
 */
$(function () {
  function toggleFields() {
    var always = $('input[name="FOCUSTRACKER_ALWAYS"]:checked').val() === '1';

    $('.focustracker-dates').toggle(!always);
    $('.focustracker-category-ids').toggle($('input[name="FOCUSTRACKER_PAGE_CATEGORY"]').is(':checked'));
    $('.focustracker-product-ids').toggle($('input[name="FOCUSTRACKER_PAGE_PRODUCT"]').is(':checked'));
  }

  $(document).on('change', 'input[name="FOCUSTRACKER_ALWAYS"], input[name^="FOCUSTRACKER_PAGE_"]', toggleFields);
  toggleFields();
});
