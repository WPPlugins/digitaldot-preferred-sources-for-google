/**
 * Front-end Scripts para digitalDot Google Preferred Sources
 * Manejo del widget flotante y de la integración avanzada del botón personalizado
 */
(function() {
    'use strict';

    var ddgps_preferred_source_sdk = null;

    // 1. Integración avanzada del SDK de Google para botones personalizados (solo en modo 'custom')
    if (window.ddgps_frontend && String(window.ddgps_frontend.sdkAllowed) === '1' && window.ddgps_frontend.buttonType === 'custom') {
        self.PREFERRED_SOURCE = self.PREFERRED_SOURCE || [];
        self.PREFERRED_SOURCE.push(function(preferredSource) {
            ddgps_preferred_source_sdk = preferredSource;
            try {
                var config = {};
                if (window.ddgps_frontend) {
                    if (window.ddgps_frontend.theme) {
                        config.theme = window.ddgps_frontend.theme;
                    }
                    if (window.ddgps_frontend.lang) {
                        config.lang = window.ddgps_frontend.lang;
                    }
                }
                preferredSource.init(config);
            } catch (err) {
                // Silencioso en producción
            }
        });
    }

    // Registro de clics (WordPress local + GA4/GTM seguro)
    function recordClick(element) {
        if (!window.ddgps_frontend) {
            return;
        }

        var wrapper = (element && element.closest) ? element.closest('[data-post-id]') : null;
        var postId = wrapper ? wrapper.getAttribute('data-post-id') : (window.ddgps_frontend.postId || 0);

        // Local aggregate counts are optional. Refresh expired public nonces on cached pages.
        if (String(window.ddgps_frontend.localTracking) === '1' && window.fetch) {
            var config = window.ddgps_frontend;
            var send = function(nonce) {
                var formData = new FormData();
                formData.append('action', 'ddgps_track_click');
                formData.append('post_id', postId);
                formData.append('nonce', nonce);
                return window.fetch(config.ajaxUrl, {method: 'POST', body: formData, credentials: 'same-origin', keepalive: true});
            };
            send(config.clickNonce).then(function(response) {
                if (response.status !== 403) { return; }
                var form = new FormData();
                form.append('action', 'ddgps_click_nonce');
                return window.fetch(config.ajaxUrl, {method: 'POST', body: form, credentials: 'same-origin'})
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        if (data.success && data.data.nonce) {
                            config.clickNonce = data.data.nonce;
                            return send(config.clickNonce);
                        }
                    });
            }).catch(function() {});
        }

        // 2. Envío a Google Analytics 4 / Google Tag Manager (si está activo y comprobado)
        if (String(window.ddgps_frontend.ga4Tracking) === '1') {
            try {
                var eventPayload = {
                    event: 'preferred_source_click',
                    post_id: window.ddgps_frontend.postId || 0,
                    post_title: window.ddgps_frontend.publicTitle || '',
                    page_url: window.ddgps_frontend.publicUrl
                };

                if (window.dataLayer && typeof window.dataLayer.push === 'function') {
                    window.dataLayer.push(eventPayload);
                } else if (typeof window.gtag === 'function') {
                    window.gtag('event', 'preferred_source_click', eventPayload);
                }
            } catch (errGA) {
                // Do not interrupt navigation if analytics is unavailable.
            }
        }
    }

    // Delegación de eventos para el botón personalizado y botón oficial
    document.addEventListener('click', function(e) {
        var target = e.target;
        var customBtn = null;
        var isButtonArea = false;

        while (target && target !== document) {
            if (target.classList && target.classList.contains('ddgps-custom-btn')) {
                customBtn = target;
                isButtonArea = true;
                break;
            }
            if (target.hasAttribute && target.hasAttribute('google-add-preferred-source-btn')) {
                isButtonArea = true;
                break;
            }
            if (target.tagName && target.tagName.toLowerCase() === 'google-preferred-source') {
                isButtonArea = true;
                break;
            }
            target = target.parentNode;
        }

        if (!isButtonArea) {
            return;
        }

        // Ignore unrelated widgets outside this plugin.
        if (!e.target.closest || !e.target.closest('.ddgps-wrapper, .ddgps-floating-widget')) { return; }
        recordClick(e.target);

        if (customBtn && !customBtn.classList.contains('ddgps-official-fallback')) {
            // Si el SDK de Google está listo, activar el flujo nativo in-page
            if (window.ddgps_frontend && String(window.ddgps_frontend.sdkAllowed) === '1' && ddgps_preferred_source_sdk && typeof ddgps_preferred_source_sdk.addPreferredSource === 'function') {
                e.preventDefault();
                try {
                    ddgps_preferred_source_sdk.addPreferredSource();
                } catch (err) {
                    if (customBtn.href) {
                        window.open(customBtn.href, '_blank', 'noopener,noreferrer');
                    }
                }
            }
        }
    });

    // Hide the direct link only when the official widget has rendered interactive markup.
    function watchOfficialButtons() {
        document.querySelectorAll('[google-add-preferred-source-btn]').forEach(function(slot) {
            var fallback = slot.parentNode.querySelector('.ddgps-official-fallback');
            if (!fallback) { return; }
            function refresh() {
                var widget = slot.querySelector('button, a, iframe, [role="button"], google-preferred-source');
                fallback.hidden = !!widget;
            }
            refresh();
            if (window.MutationObserver) {
                new MutationObserver(refresh).observe(slot, {childList: true, subtree: true});
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watchOfficialButtons);
    } else {
        watchOfficialButtons();
    }

    // 2. Manejo del widget flotante (persistente por sesión)
    document.addEventListener('DOMContentLoaded', function() {
        var widget = document.getElementById('ddgps-floating-widget');
        if (!widget) {
            return;
        }

        var storageKey = 'ddgps_floating_dismissed';

        // Comprobar si ya fue cerrado en la sesión actual
        try {
            if (window.sessionStorage && window.sessionStorage.getItem(storageKey) === '1') {
                widget.style.display = 'none';
                return;
            }
        } catch (e) {
            // Manejo de restricciones en almacenamiento local/sesión
        }

        // Manejo del botón de cerrar
        var closeBtn = document.getElementById('ddgps-floating-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function(e) {
                e.preventDefault();
                widget.classList.add('ddgps-hidden');

                try {
                    if (window.sessionStorage) {
                        window.sessionStorage.setItem(storageKey, '1');
                    }
                } catch (err) {}

                setTimeout(function() {
                    widget.style.display = 'none';
                }, 250);
            });
        }
    });
})();

