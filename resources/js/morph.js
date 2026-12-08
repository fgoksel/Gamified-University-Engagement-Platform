// Sprint 5 (U30): the event title a person clicks grows into the heading of the event page,
// on top of the cross-fade between pages (app.js). The clicked title gets the shared
// view-transition name for this one visit; the event page's heading always has it (the
// morph-event-title class in app.css). Only one element on a page carries the name at a time,
// so other page changes stay a plain cross-fade. Under reduced motion no transition runs at all.

let named = null;

export function morphTitle(event) {
    // A new tab or window: no page change here, so nothing to name.
    if (
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
    ) {
        return;
    }

    // The heading block, not the inline link: a title on two lines would split an inline box,
    // and a split box cannot carry a view-transition name.
    const element =
        event.currentTarget.closest("h2, h3") ?? event.currentTarget;

    if (named && named !== element) {
        named.style.viewTransitionName = "";
    }
    element.style.viewTransitionName = "event-title";
    named = element;
}
