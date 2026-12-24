<?php
defined('\ABSPATH') || exit;

if (!function_exists('cegg_price_alert_js')):

    function cegg_price_alert_js()
    {
?>
        <script>
            "use strict";
            document.addEventListener('DOMContentLoaded', function() {

                var forms = document.querySelectorAll('.cegg-price-alert-form');

                var ajaxurl = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;
                var nonce = <?php echo json_encode(wp_create_nonce('cegg-price-alert')); ?>;

                var errorText = <?php echo json_encode(\ContentEgg\application\Translator::translate('Something went wrong. Please try again.')); ?>;

                forms.forEach(function(form) {
                    form.addEventListener('submit', function(event) {
                        event.preventDefault();
                        var wrap = form;

                        var formData = new FormData(form);

                        wrap.querySelector('.cegg-price-loading-image').style.display = 'block';
                        wrap.querySelector('.cegg-price-alert-result-error').style.display = 'none';
                        form.querySelectorAll('input, button').forEach(function(el) {
                            el.disabled = true;
                        });

                        var url = ajaxurl + '?action=start_tracking';

                        // The nonce printed above may be stale on a cached page:
                        // ask for a fresh one, and keep the printed one if that fails.
                        fetch(ajaxurl + '?action=cegg_alert_nonce', {
                                cache: 'no-store'
                            })
                            .then(function(response) {
                                return response.json();
                            })
                            .then(function(result) {
                                return result && result.nonce ? result.nonce : nonce;
                            }, function() {
                                return nonce;
                            })
                            .then(function(freshNonce) {
                                formData.set('nonce', freshNonce);
                                return fetch(url, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/x-www-form-urlencoded',
                                    },
                                    body: new URLSearchParams(formData).toString(),
                                });
                            })
                            .then(function(response) {
                                return response.json();
                            })
                            .then(function(result) {
                                if (result.status == 'success') {
                                    var successElem = wrap.querySelector('.cegg-price-alert-result-succcess');
                                    successElem.style.display = 'block';
                                    successElem.innerHTML = result.message;
                                    form.classList.add('cegg-pa-sent');
                                    wrap.querySelector('.cegg-price-loading-image').style.display = 'none';
                                } else {
                                    form.querySelectorAll('input, button').forEach(function(el) {
                                        el.disabled = false;
                                    });
                                    var errorElem = wrap.querySelector('.cegg-price-alert-result-error');
                                    errorElem.style.display = 'block';
                                    errorElem.innerHTML = result.message;
                                    wrap.querySelector('.cegg-price-loading-image').style.display = 'none';
                                }
                            })
                            .catch(function(error) {
                                form.querySelectorAll('input, button').forEach(function(el) {
                                    el.disabled = false;
                                });
                                var errorElem = wrap.querySelector('.cegg-price-alert-result-error');
                                errorElem.style.display = 'block';
                                errorElem.textContent = errorText;
                                wrap.querySelector('.cegg-price-loading-image').style.display = 'none';
                            });
                    });
                });
            });
        </script>
<?php
    }
    cegg_price_alert_js();
endif;

?>