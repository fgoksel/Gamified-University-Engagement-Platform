// Run with: node --test tests/js
import assert from "node:assert/strict";
import { test } from "node:test";
import { datesFor, dateLocaleFor } from "../../resources/js/dates.js";

process.env.TZ = "UTC";

const moment = "2026-12-06T19:30:00Z"; // a Sunday
const datesIn = (lang) => datesFor(dateLocaleFor(lang));

test("English and the made-up test language read the same", () => {
    for (const lang of ["en", "qps", ""]) {
        const d = datesIn(lang);
        assert.equal(dateLocaleFor(lang), "en-GB");
        assert.equal(d.shortDate(moment), "6 Dec 2026");
        assert.equal(d.dateWithWeekday(moment), "Sun, 6 Dec 2026");
        assert.equal(d.dateTime(moment), "6 Dec 2026, 19:30");
        assert.equal(d.time(moment), "19:30");
        assert.deepEqual(d.dayTile(moment), {
            month: "Dec",
            day: "6",
            weekday: "Sun",
        });
        assert.equal(d.number(12345), "12,345");
    }
});

test("Hungarian uses its own format", () => {
    const d = datesIn("hu");
    assert.equal(dateLocaleFor("hu_HU"), "hu-HU");
    assert.equal(d.shortDate(moment), "2026. dec. 6.");
    assert.equal(d.dateTime(moment), "2026. dec. 6. 19:30");
    assert.equal(d.time(moment), "19:30");
});

test("a timestamp works like an ISO string", () => {
    assert.equal(
        datesIn("en").dateTime(Date.parse(moment)),
        "6 Dec 2026, 19:30",
    );
});

test("empty or invalid input gives an empty text", () => {
    const d = datesIn("en");
    for (const bad of [null, undefined, "", "not a date"]) {
        assert.equal(d.dateTime(bad), "");
        assert.equal(d.shortDate(bad), "");
        assert.equal(d.dayTile(bad).month, "");
    }
});
