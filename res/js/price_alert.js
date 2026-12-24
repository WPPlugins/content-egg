"use strict";

jQuery(document).ready(function () {
  jQuery(".cegg-price-alert-wrap form :input").each(function () {
    jQuery(this).on("input", function () {
      var $form = jQuery(this);
      var $wrap = $form.closest(".cegg-price-alert-wrap");
      var $agree = $wrap.find(".price-alert-agree-wrap");
      var $email = $wrap.find('input[name="email"]');
      if ($email.val().length > 3 && $agree.is(":hidden")) $agree.show(500);
    });
  });

  jQuery(".cegg-price-alert-wrap form").on("submit", function (event) {
    event.preventDefault();
    var $form = jQuery(this);
    var $wrap = $form.closest(".cegg-price-alert-wrap");
    var serialized = $form.serialize();
    $wrap.find(".cegg-price-loading-image").show();
    $wrap.find(".cegg-price-alert-result-error").hide();
    $form.find("input, button").prop("disabled", true);

    function showError(message) {
      $form.find("input, button").prop("disabled", false);
      $wrap.find(".cegg-price-alert-result-error").show();
      $wrap.find(".cegg-price-alert-result-error").html(message);
      $wrap.find(".cegg-price-loading-image").hide();
    }

    function submit(nonce) {
      jQuery.ajax({
        url: ceggPriceAlert.ajaxurl + "?action=start_tracking",
        type: "post",
        dataType: "json",
        data: serialized + "&nonce=" + encodeURIComponent(nonce),
        success: function (result) {
          if (result.status == "success") {
            $wrap.find(".cegg-price-alert-result-succcess").show();
            $wrap
              .find(".cegg-price-alert-result-succcess")
              .html(result.message);
            $wrap.find(".cegg-price-loading-image").hide();
          } else {
            showError(result.message);
          }
        },
        error: function () {
          showError(
            ceggPriceAlert.error || "Something went wrong. Please try again.",
          );
        },
      });
    }

    // The nonce printed in a cached page may have expired; ask for a fresh
    // one, and use the printed one when that fails.
    jQuery
      .ajax({
        url: ceggPriceAlert.ajaxurl + "?action=cegg_alert_nonce",
        type: "get",
        dataType: "json",
        cache: false,
      })
      .done(function (result) {
        submit(result && result.nonce ? result.nonce : ceggPriceAlert.nonce);
      })
      .fail(function () {
        submit(ceggPriceAlert.nonce);
      });
  });
});
