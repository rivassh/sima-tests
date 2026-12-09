/**
 * mockApi.js — Toggleable mock layer for the SIMA frontend.
 *
 * When `window.SIMA_USE_MOCKS` is true (default in non-production), this module
 * wraps `window.fetch` so that any request to an `/api/*` endpoint is served
 * from a static JSON fixture under `public/mock/` with realistic latency,
 * instead of hitting the real backend. Non-API requests pass through untouched.
 *
 * This lets every WBS-listed Blade page render fully-populated UI with mock data
 * while leaving backend integration pending. Set `window.SIMA_USE_MOCKS = false`
 * (or serve with APP_ENV=production) to disable interception entirely.
 */
(function () {
    'use strict';

    if (window.__SIMA_MOCK_API_INSTALLED__) return;
    window.__SIMA_MOCK_API_INSTALLED__ = true;

    var DEFAULT_LATENCY = 350;

    function mocksEnabled() {
        if (typeof window.SIMA_USE_MOCKS === 'boolean') return window.SIMA_USE_MOCKS;
        return true;
    }

    function latency() {
        var n = Number(window.SIMA_MOCK_LATENCY);
        return Number.isFinite(n) && n >= 0 ? n : DEFAULT_LATENCY;
    }

    // Map an /api/* path (with query string) to a static fixture path under /mock/.
    // Explicit overrides can be registered via SIMA_MOCK_ROUTES for one-offs.
    var overrides = window.SIMA_MOCK_ROUTES || {};

    function stripQuery(url) {
        var i = url.indexOf('?');
        return i === -1 ? url : url.slice(0, i);
    }

    // Endpoints that must always hit the real backend (streaming, auth, CSRF,
    // mutations the mock layer cannot meaningfully emulate). Kept out of the
    // mock layer so the live chat SSE stream and auth flows keep working.
    var PASSTHROUGH = [
        /\/chat\/completions$/,   // SSE streaming (v1/v2)
        /\/chat\/collect/,        // live collection channel
        /\/chat\/sync$/,
        /\/chat\/stats$/,
        /\/chat\/jobvision\//,
        /\/chat\/conversations\/[^/]+$/, // per-conversation messages
        /\/sanctum\//,
        /\/broadcasting\//,
        /\/login$/,
        /\/logout$/,
        /\/otp/
    ];

    function isPassthrough(path) {
        for (var i = 0; i < PASSTHROUGH.length; i++) {
            if (PASSTHROUGH[i].test(path)) return true;
        }
        return false;
    }

    function resolveFixture(pathname, method) {
        if (overrides[pathname]) return overrides[pathname];

        var p = pathname.replace(/^\/+/, '');
        var candidates = [
            '/mock/' + p + '.json',
            '/mock/' + p + '/index.json'
        ];

        // Common parameterized REST patterns -> a single representative fixture.
        // A rule may specify `method` to match a specific HTTP verb.
        var rules = [
            { re: /^api\/v1\/hr\/candidates\/search$/, to: '/mock/hr/candidates-search.json' },
            { re: /^api\/v1\/hr\/candidates\/filters$/, to: '/mock/hr/candidates-filters.json' },
            { re: /^api\/v1\/hr\/candidates-stats$/, to: '/mock/hr/candidates-stats.json' },
            { re: /^api\/v1\/hr\/candidates$/, to: '/mock/hr/candidates.json' },
            { re: /^api\/v1\/hr\/jobs$/, to: '/mock/hr/jobs.json' },
            { re: /^api\/v1\/hr\/users\/[^/]+\/personnel-documents$/, to: '/mock/hr/my-personnel-documents.json' },
            { re: /^api\/v1\/hr\/users$/, to: '/mock/hr/users.json' },
            { re: /^api\/v1\/hr\/users\/[^/]+$/, method: 'PUT', to: '/mock/hr/user-update.json' },
            { re: /^api\/v1\/hr\/users\/[^/]+$/, to: '/mock/hr/users.json' },
            { re: /^api\/v1\/hr\/departments\/tree$/, to: '/mock/hr/departments-tree.json' },
            { re: /^api\/v1\/hr\/stats\/overview$/, to: '/mock/hr/stats-overview.json' },
            { re: /^api\/v1\/hr\/form-assignments\/[^/]+\/send$/, to: '/mock/hr/form-assignment-send.json' },
            { re: /^api\/v1\/hr\/form-assignments$/, to: '/mock/hr/form-assignments.json' },
            { re: /^api\/v1\/my-personnel-documents$/, to: '/mock/hr/my-personnel-documents.json' },
            { re: /^api\/v1\/my-requests\/sync$/, to: '/mock/hr/my-requests.json' },
            { re: /^api\/v1\/my-requests$/, to: '/mock/hr/my-requests.json' },
            { re: /^api\/v1\/inbox$/, to: '/mock/hr/inbox.json' },
            { re: /^api\/v1\/process-list$/, to: '/mock/processmaker/process-list.json' },
            { re: /^api\/v1\/my-forms\/[^/]+\/verify-phone$/, to: '/mock/processmaker/verify-phone.json' },
            { re: /^api\/v1\/my-forms\/[^/]+\/draft$/, to: '/mock/processmaker/draft-result.json' },
            { re: /^api\/v1\/my-forms\/[^/]+\/submit$/, to: '/mock/processmaker/submission-result.json' },
            { re: /^api\/v1\/my-forms\/[^/]+$/, to: '/mock/processmaker/my-form.json' },
            { re: /^api\/v1\/chat\/conversations$/, to: '/mock/chat/conversations.json' },
            { re: /^api\/v1\/generative-ui\/dashboard-schema$/, to: '/mock/generative-ui/dashboard-schema.json' },
            { re: /^api\/dashboard\/schema$/, to: '/mock/generative-ui/widgets.json' },
            { re: /^api\/v1\/linkedin\/sources$/, to: '/mock/linkedin/sources.json' },
            { re: /^api\/v1\/linkedin\/sync$/, to: '/mock/linkedin/sources.json' }
        ];

        for (var i = 0; i < rules.length; i++) {
            if (rules[i].method && rules[i].method !== method) continue;
            if (rules[i].re.test(p)) return rules[i].to;
        }

        return candidates[0];
    }

    function jsonResponse(obj, status) {
        return new Response(JSON.stringify(obj), {
            status: status || 200,
            headers: { 'Content-Type': 'application/json' }
        });
    }

    var nativeFetch = window.fetch ? window.fetch.bind(window) : null;

    function wait(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    window.fetch = function (input, init) {
        var url = typeof input === 'string' ? input : (input && input.url) || '';
        var path = stripQuery(url);
        var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();

        if (!mocksEnabled() || path.indexOf('/api/') !== 0 || isPassthrough(path) || !nativeFetch) {
            return nativeFetch ? nativeFetch(input, init) : Promise.reject(new Error('fetch unavailable'));
        }

        var fixture = resolveFixture(path, method);
        return wait(latency()).then(function () {
            return nativeFetch(fixture, { cache: 'no-store' }).then(function (resp) {
                if (!resp.ok) {
                    // Missing fixture: fail soft with an empty-but-valid payload so
                    // pages degrade gracefully instead of throwing.
                    console.warn('[mockApi] No fixture for', method, path, '(tried', fixture + ')');
                    return jsonResponse({ data: [] });
                }
                return resp.json().then(function (obj) {
                    return jsonResponse(obj, 200);
                });
            });
        });
    };

    window.simaMockApi = {
        enabled: mocksEnabled,
        setEnabled: function (v) { window.SIMA_USE_MOCKS = !!v; },
        resolveFixture: resolveFixture
    };
})();