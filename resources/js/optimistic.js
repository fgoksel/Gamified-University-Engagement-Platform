// Optimistic updates (Sprint 5, U11): the screen changes at once, before the server answers.
// Inertia passes the page's props to these and puts the returned ones back if the request fails,
// so a refusal never leaves a wrong state behind.

// The student's status right after applying: a place while there are places (first come, first
// served), the waitlist when full, waiting for the organiser's choice in selection mode. The
// server's answer replaces it a moment later.
export function statusAfterApplying(event) {
    if (event.application_type === "teacher_select") return "pending";
    return event.places_left === undefined || event.places_left > 0
        ? "accepted"
        : "waitlisted";
}

// Update one event wherever this page keeps it: the event page ("event") or the list of All
// events ("events.data"). Returns only the props that changed.
export function withEvent(props, id, change) {
    const update = (event) =>
        event && event.id === id ? { ...event, ...change(event) } : event;
    const changed = {};

    if (props.event?.id === id) {
        changed.event = update(props.event);
    }
    if (Array.isArray(props.events?.data)) {
        changed.events = {
            ...props.events,
            data: props.events.data.map(update),
        };
    }
    return changed;
}

// Pin or unpin one leaderboard in this page's lists.
export function withPin(props, id, pinned) {
    const changed = {};
    for (const key of ["leaderboards", "highlighted"]) {
        if (Array.isArray(props[key])) {
            changed[key] = props[key].map((board) =>
                board.id === id ? { ...board, highlighted: pinned } : board,
            );
        }
    }
    return changed;
}
