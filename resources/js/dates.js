// The one place dates and numbers are written out (Task #139). Pages call these and never
// toLocaleString() or their own formatter, so one date reads the same on every screen.
//
// The language is the server's <html lang>, like i18n.js, which hands dateLocale on from here.
// This file does not import i18n.js: that needs Vite, and this one is tested with plain Node.

// British English writes "Thu 26 Nov 2026, 13:22" with a 24-hour clock, as the server does. Any
// other language, the made-up test language (qps) included, reads as British English.
const DATE_LOCALES = { en: "en-GB", hu: "hu-HU" };

export const dateLocaleFor = (lang) =>
    DATE_LOCALES[(lang || "").split(/[-_]/)[0]] ?? "en-GB";

export const dateLocale = dateLocaleFor(
    typeof document === "undefined" ? "" : document.documentElement.lang,
);

const SHORT_DATE = { day: "numeric", month: "short", year: "numeric" };
const TIME = { hour: "2-digit", minute: "2-digit" };

/**
 * The formatters of one date locale. Each takes an ISO string or a timestamp and gives "" for an
 * empty or invalid one.
 */
export function datesFor(tag) {
    const make = (options, pick = (text) => text) => {
        const formatter = new Intl.DateTimeFormat(tag, options);

        return (value) => {
            if (value === null || value === undefined || value === "") {
                return "";
            }
            const date = new Date(value);

            return Number.isNaN(date.getTime())
                ? ""
                : pick(formatter.format(date));
        };
    };
    const month = make({ month: "short" });
    const day = make({ day: "numeric" });
    const weekday = make({ weekday: "short" });
    const number = new Intl.NumberFormat(tag);

    return {
        shortDate: make(SHORT_DATE),
        dateWithWeekday: make({ weekday: "short", ...SHORT_DATE }),
        dateTime: make({ ...SHORT_DATE, ...TIME }),
        time: make(TIME),
        // The block of a card: "Dec", "6", "Sun".
        dayTile: (value) => ({
            month: month(value),
            day: day(value),
            weekday: weekday(value),
        }),
        number: (value) => number.format(value),
    };
}

const app = datesFor(dateLocale);

export const shortDate = app.shortDate;
export const dateWithWeekday = app.dateWithWeekday;
export const dateTime = app.dateTime;
export const time = app.time;
export const dayTile = app.dayTile;
export const formatNumber = app.number;
