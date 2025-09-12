jQuery(function($){
  var wrapper = $('#mbp_upcs_wrapper');
  $('#mbp_add_upc').on('click', function(e){
    e.preventDefault();
    wrapper.append('<p class="form-field"><input type="text" name="mbp_upcs[]" value="" /> <a href="#" class="button mbp-remove">'+mbp_admin.remove_text+'</a></p>');
  });
  wrapper.on('click', '.mbp-remove', function(e){
    e.preventDefault();
    $(this).closest('p.form-field').remove();
  });
});
