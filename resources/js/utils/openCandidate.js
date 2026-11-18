/**
 * Navigate to a candidate's profile page (پرونده).
 *
 * Widgets rendered through WidgetRenderer cannot forward Vue emits up through
 * the generic renderer, so leaf widgets call this directly instead of emitting.
 * The target is the server-rendered profile route (`hr.candidates.show`), not
 * the JSON API endpoint.
 */
export function openCandidate(id) {
    if (!id) {
        return
    }

    window.location.href = '/hr/candidates/' + encodeURIComponent(id)
}