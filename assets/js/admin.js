/**
 * Scripts para el panel de administración de digitalDot Google Preferred Sources
 */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        // Control de visibilidad para las sub-opciones del botón flotante
        var radios = document.querySelectorAll('.ddgps-placement-radio');
        var suboptions = document.getElementById('ddgps-floating-suboptions');

        if (radios.length && suboptions) {
            radios.forEach(function(radio) {
                radio.addEventListener('change', function() {
                    if (this.value === 'floating') {
                        suboptions.classList.remove('ddgps-hidden-element');
                    } else {
                        suboptions.classList.add('ddgps-hidden-element');
                    }
                });
            });
        }

        // Control de visibilidad para el campo de texto del botón personalizado
        var btnTypeRadios = document.querySelectorAll('.ddgps-button-type-radio');
        var btnTextRow = document.getElementById('ddgps-custom-btn-text-row');

        if (btnTypeRadios.length && btnTextRow) {
            var trContainer = btnTextRow.closest('tr') || btnTextRow;
            var updateBtnTextVisibility = function() {
                var checkedRadio = document.querySelector('.ddgps-button-type-radio:checked');
                if (checkedRadio && checkedRadio.value === 'custom') {
                    trContainer.style.display = '';
                    btnTextRow.classList.remove('ddgps-hidden-element');
                } else {
                    trContainer.style.display = 'none';
                    btnTextRow.classList.add('ddgps-hidden-element');
                }
            };

            btnTypeRadios.forEach(function(radio) {
                radio.addEventListener('change', updateBtnTextVisibility);
            });
            updateBtnTextVisibility();
        }

        // Botón para copiar el shortcode al portapapeles
        var copyBtn = document.getElementById('ddgps-copy-shortcode');
        var codeElement = document.getElementById('ddgps-shortcode-text');

        if (copyBtn && codeElement) {
            var i18n = window.ddgps_admin || {
                copyText: 'Copy',
                copiedText: 'Copied!'
            };

            copyBtn.addEventListener('click', function(e) {
                e.preventDefault();
                var textToCopy = codeElement.textContent.trim();

                var onSuccess = function() {
                    copyBtn.textContent = i18n.copiedText;
                    setTimeout(function() {
                        copyBtn.textContent = i18n.copyText;
                    }, 2000);
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(textToCopy).then(onSuccess).catch(function() {
                        fallbackCopy(codeElement, onSuccess);
                    });
                } else {
                    fallbackCopy(codeElement, onSuccess);
                }
            });
        }

        // Activar / Desactivar log de diagnóstico mediante AJAX
        var toggleLogBtn = document.getElementById('ddgps-toggle-log-btn');
        var logBadge = document.getElementById('ddgps-log-status-badge');

        if (toggleLogBtn) {
            toggleLogBtn.addEventListener('click', function(e) {
                e.preventDefault();
                var i18n = window.ddgps_admin || {};
                toggleLogBtn.disabled = true;

                var formData = new FormData();
                formData.append('action', 'ddgps_toggle_log');
                formData.append('nonce', i18n.nonce || '');

                fetch(i18n.ajaxUrl || 'admin-ajax.php', {
                    method: 'POST',
                    body: formData
                })
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    toggleLogBtn.disabled = false;
                    if (data && data.success) {
                        var isEnabled = !!data.data.enabled;
                        toggleLogBtn.textContent = data.data.label;
                        toggleLogBtn.setAttribute('data-enabled', isEnabled ? '1' : '0');

                        if (isEnabled) {
                            toggleLogBtn.classList.remove('button-primary');
                            toggleLogBtn.classList.add('button-secondary');
                        } else {
                            toggleLogBtn.classList.remove('button-secondary');
                            toggleLogBtn.classList.add('button-primary');
                        }

                        if (logBadge) {
                            logBadge.textContent = data.data.badge;
                            if (isEnabled) {
                                logBadge.classList.remove('ddgps-status--inactive');
                                logBadge.classList.add('ddgps-status--active');
                            } else {
                                logBadge.classList.remove('ddgps-status--active');
                                logBadge.classList.add('ddgps-status--inactive');
                            }
                        }
                    }
                })
                .catch(function() {
                    toggleLogBtn.disabled = false;
                });
            });
        }

        // Vaciar log de diagnóstico mediante AJAX
        var clearBtn = document.getElementById('ddgps-clear-logs-btn');
        var logTextarea = document.getElementById('ddgps-diagnostic-log-view');

        if (clearBtn && logTextarea) {
            clearBtn.addEventListener('click', function(e) {
                e.preventDefault();
                var i18n = window.ddgps_admin || {};
                var originalText = clearBtn.textContent;

                clearBtn.disabled = true;
                clearBtn.textContent = i18n.clearing || 'Clearing...';

                var formData = new FormData();
                formData.append('action', 'ddgps_clear_logs');
                formData.append('nonce', i18n.nonce || '');

                fetch(i18n.ajaxUrl || 'admin-ajax.php', {
                    method: 'POST',
                    body: formData
                })
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    clearBtn.disabled = false;
                    if (data && data.success) {
                        clearBtn.textContent = i18n.cleared || 'Log cleared!';
                        logTextarea.value = i18n.emptyLog || '';
                    } else {
                        clearBtn.textContent = i18n.clearText || originalText;
                    }
                    setTimeout(function() {
                        clearBtn.textContent = i18n.clearText || originalText;
                    }, 2000);
                })
                .catch(function() {
                    clearBtn.disabled = false;
                    clearBtn.textContent = i18n.clearText || originalText;
                });
            });
        }

        function fallbackCopy(targetElement, callback) {
            try {
                var range = document.createRange();
                range.selectNodeContents(targetElement);
                var selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
                var successful = document.execCommand('copy');
                selection.removeAllRanges();
                if (successful && typeof callback === 'function') {
                    callback();
                }
            } catch (err) {
                // Fallback silencioso si el portapapeles no está disponible
            }
        }
    });
})();

