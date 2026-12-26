/**
 * DAODES Web analytics.
 *
 * PostHog is loaded only after explicit cookie consent. We deliberately keep
 * autocapture, session recording, user identification and form capture off.
 * Page URLs are sanitized so query strings and fragments are never transmitted.
 */
(function () {
    'use strict';

    const PROJECT_TOKEN = 'phc_noER5XrZZiGQJue6CazGyeR9zbQRmrkWEEjDknbQdWk9';
    const API_HOST = 'https://eu.i.posthog.com';
    const ASSET_HOST = 'https://eu-assets.i.posthog.com';

    function hasAnalyticsConsent() {
        try {
            const choice = window.localStorage.getItem('cookie_choice');

            // An explicit rejection always wins over a stale server cookie.
            if (choice === 'rejected') return false;
            if (choice === 'accepted') return true;

            return document.cookie.split(';').some((item) => {
                return item.trim() === 'cookie_consent=accepted';
            });
        } catch (_) {
            // If consent state cannot be read, fail closed.
            return false;
        }
    }

    function stopAnalytics() {
        if (window.posthog && typeof window.posthog.opt_out_capturing === 'function') {
            window.posthog.opt_out_capturing();
        }
    }

    function initializePostHogAnalytics() {
        if (!hasAnalyticsConsent()) return;
        if (window.__daodesPostHogInitialized || window.__daodesPostHogLoading) return;

        window.__daodesPostHogLoading = true;

        const script = document.createElement('script');
        script.async = true;
        script.src = ASSET_HOST + '/static/array.js';

        script.onload = function () {
            window.__daodesPostHogLoading = false;

            // Consent may have changed while the SDK was downloading.
            if (!hasAnalyticsConsent()) return;
            if (!window.posthog || typeof window.posthog.init !== 'function') return;

            window.posthog.init(PROJECT_TOKEN, {
                api_host: API_HOST,
                autocapture: false,
                capture_pageview: false,
                capture_pageleave: false,
                disable_session_recording: true,
                disable_surveys: true,
                persistence: 'localStorage',
                person_profiles: 'identified_only',
                property_denylist: ['$referrer', '$referring_domain'],
                before_send: function (event) {
                    if (!hasAnalyticsConsent()) return null;

                    if (event && event.properties && event.properties.$current_url) {
                        try {
                            const url = new URL(event.properties.$current_url);
                            event.properties.$current_url = url.origin + url.pathname;
                        } catch (_) {
                            delete event.properties.$current_url;
                        }
                    }

                    if (event && event.properties) {
                        delete event.properties.$referrer;
                        delete event.properties.$referring_domain;
                    }

                    return event;
                },
                loaded: function (client) {
                    if (!hasAnalyticsConsent()) {
                        client.opt_out_capturing();
                        return;
                    }

                    window.__daodesPostHogInitialized = true;
                    // Send only a sanitized page path; never include query/hash.
                    client.capture('$pageview', {
                        $current_url: window.location.origin + window.location.pathname,
                        $pathname: window.location.pathname,
                    });
                },
            });
        };

        script.onerror = function () {
            window.__daodesPostHogLoading = false;
        };

        document.head.appendChild(script);
    }

    window.initializePostHogAnalytics = initializePostHogAnalytics;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializePostHogAnalytics, { once: true });
    } else {
        initializePostHogAnalytics();
    }

    window.addEventListener('storage', function (event) {
        if (event.key !== 'cookie_choice') return;

        if (event.newValue === 'accepted') {
            initializePostHogAnalytics();
        } else if (event.newValue === 'rejected') {
            stopAnalytics();
        }
    });
})();
