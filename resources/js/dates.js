// The one place dates and numbers are written out (Task #139). Pages call these and never
// toLocaleString() or their own formatter, so one date reads the same on every screen.
//
// The language is the server's <html lang>, like i18n.js. Not imported from there: i18n.js
// needs Vite, and this file is tested with plain Node.

// English and the made-up test language (qps, which Intl does not know) read as en-GB.
const tagFor = (lang) =>
    !lang || lang === "en" || lang === "qps" ? "en-GB" : lang.replace("_", "-");

const parts = {
    shortDate: { day: "numeric", month: "short", year: "numeric" },
    dateWithWeekday: {
        weekday: "short",
        day: "numeric",
        month: "short",
        year: "numeric",
    },
    dateTime: {
        day: "numeric",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    },
    time: { hour: "2-digit", minute: "2-digit" },
};

/**
 * The formatters of one language. Each takes an ISO string or a timestamp and gives "" for
 * an empty or invalid one.
 */
export function datesFor(lang) {
    const tag = tagFor(lang);
    const make = (options) => {
        const formatter = new Intl.DateTimeFormat(tag, options);

        return (value) => {
            if (value === null || value === undefined || value === "") {
                return "";
            }
            const date = new Date(value);

            return Number.isNaN(date.getTime()) ? "" : formatter.format(date);
        };
    };
    const number = new Intl.NumberFormat(tag);

    return {
        shortDate: make(parts.shortDate),
        dateWithWeekday: make(parts.dateWithWeekday),
        dateTime: make(parts.dateTime),
        time: make(parts.time),
        number: (value) => number.format(value),
    };
}

const app = datesFor(
    typeof document === "undefined" ? "" : document.documentElement.lang,
);

export const shortDate = app.shortDate;
export const dateWithWeekday = app.dateWithWeekday;
export const dateTime = app.dateTime;
export const time = app.time;
export const formatNumber = app.number;
