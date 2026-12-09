import { t, tc } from "./i18n.js";

// Short and spoken forms of a span of time, from seconds the server counted (Task #92, moved here
// for the Now card of Sprint 5, U1): "2 d 4 h" on screen, "2 days and 4 hours" for screen readers.

export function inWords(seconds) {
    const minutes = Math.max(1, Math.ceil(seconds / 60));
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const rest = minutes % 60;

    if (days > 0) {
        return hours > 0
            ? t("home.countdown.days_hours", { days, hours })
            : t("home.countdown.days", { days });
    }
    if (hours > 0) {
        return rest > 0
            ? t("home.countdown.hours_minutes", { hours, rest })
            : t("home.countdown.hours", { hours });
    }
    return t("home.countdown.minutes", { rest });
}

export function inFullWords(seconds) {
    const minutes = Math.max(1, Math.ceil(seconds / 60));
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const rest = minutes % 60;
    const parts = [
        days > 0 ? tc("home.full_words.days", days) : null,
        hours > 0 ? tc("home.full_words.hours", hours) : null,
        days === 0 && rest > 0 ? tc("home.full_words.minutes", rest) : null,
    ].filter(Boolean);

    return parts.length === 2
        ? t("home.full_words.two", { first: parts[0], second: parts[1] })
        : (parts[0] ?? "");
}
