/**
 * DAODES Web analytics.
 *
 * PostHog is initialized only after explicit cookie consent. Autocapture,
 * session recording, page-leave capture, surveys and user identification stay off.
 * Page URLs are sanitized so query strings and fragments are never transmitted.
 */
(function () {
    'use strict';

    const PROJECT_TOKEN = 'phc_noER5XrZZiGQJue6CazGyeR9zbQRmrkWEEjDknbQdWk9';
    const API_HOST = 'https://eu.i.posthog.com';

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

    function getSafePagePath(pathname) {
        const firstSegment = String(pathname || '/').split('/').filter(Boolean)[0] || '';
        if (!firstSegment) return '/';
        return /^\\d+$/.test(firstSegment) ? '/:id' : '/' + firstSegment;
    }

    function stopAnalytics() {
        if (window.posthog && typeof window.posthog.opt_out_capturing === 'function') {
            window.posthog.opt_out_capturing();
        }
    }

    function installPostHogLoader() {
        // Official PostHog browser loader: creates the command queue before
        // loading the EU SDK, so init/capture/opt-out calls are not lost.
        (function (t, e) {
            var o, n, p, r;
            e.__SV || (
                window.posthog = e,
                e._i = [],
                e.init = function (i, s, a) {
                    function g(t, e) {
                        var o = e.split('.');
                        2 == o.length && (t = t[o[0]], e = o[1]);
                        t[e] = function () {
                            t.push([e].concat(Array.prototype.slice.call(arguments, 0)));
                        };
                    }
                    (p = t.createElement('script')).type = 'text/javascript';
                    p.crossOrigin = 'anonymous';
                    p.async = true;
                    p.src = s.api_host.replace('.i.posthog.com', '-assets.i.posthog.com') + '/static/array.js';
                    (r = t.getElementsByTagName('script')[0]).parentNode.insertBefore(p, r);
                    var u = e;
                    void 0 !== a ? u = e[a] = [] : a = 'posthog';
                    u.people = u.people || [];
                    o = 'init capture register register_once register_for_session unregister unregister_for_session getFeatureFlag getFeatureFlagResult isFeatureEnabled reloadFeatureFlags updateEarlyAccessFeatureEnrollment getEarlyAccessFeatures on onFeatureFlags getSurveys getActiveMatchingSurveys renderSurvey canRenderSurvey getNextSurveyStep identify setPersonProperties group resetGroups setGroupPropertiesForFlags resetPersonPropertiesForFlags reset resetGroups get_distinct_id getGroups get_session_id get_session_replay_url alias setGroupPropertiesForFlags captureException opt_in_capturing opt_out_capturing has_opted_in_capturing has_opted_out_capturing clear_opt_in_out_capturing'.split(' ');
                    for (n = 0; n < o.length; n++) g(u, o[n]);
                    e._i.push([i, s, a]);
                },
                e.__SV = 1
            );
        })(document, window.posthog || []);
    }

    function initializePostHogAnalytics() {
        if (!hasAnalyticsConsent()) return;

        if (window.__daodesPostHogInitialized) {
            window.posthog?.opt_in_capturing?.();
            return;
        }

        if (window.__daodesPostHogLoading) return;
        window.__daodesPostHogLoading = true;

        installPostHogLoader();

        if (!window.posthog || typeof window.posthog.init !== 'function') {
            window.__daodesPostHogLoading = false;
            return;
        }

        window.posthog.init(PROJECT_TOKEN, {
            api_host: API_HOST,
            defaults: '2026-08-30',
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
                        const safePath = getSafePagePath(url.pathname);
                        event.properties.$current_url = url.origin + safePath;
                        if (event.properties.$pathname) {
                            event.properties.$pathname = safePath;
                        }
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
                window.__daodesPostHogLoading = false;

                if (!hasAnalyticsConsent()) {
                    client.opt_out_capturing();
                    return;
                }

                client.opt_in_capturing();
                window.__daodesPostHogInitialized = true;

                // Keep only the top-level route; dynamic path segments are excluded.
                const safePath = getSafePagePath(window.location.pathname);
                client.capture('$pageview', {
                    $current_url: window.location.origin + safePath,
                    $pathname: safePath,
                });
            },
        });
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
