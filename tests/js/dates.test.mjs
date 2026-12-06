// Run with: node --test tests/js
import assert from "node:assert/strict";
import { test } from "node:test";
import { datesFor } from "../../resources/js/dates.js";

process.env.TZ = "UTC";

const moment = "2026-12-06T19:30:00Z"; // a Sunday

test("English and the made-up test language read the same", () => {
    for (const lang of ["en", "qps", ""]) {
        const d = datesFor(lang);
        assert.equal(d.shortDate(moment), "6 Dec 2026");
        assert.equal(d.dateWithWeekday(moment), "Sun, 6 Dec 2026");
        assert.equal(d.dateTime(moment), "6 Dec 2026, 19:30");
        assert.equal(d.time(moment), "19:30");
        assert.equal(d.number(12345), "12,345");
    }
});

test("Hungarian uses its own format", () => {
    const d = datesFor("hu");
    assert.equal(d.shortDate(moment), "2026. dec. 6.");
    assert.equal(d.dateTime(moment), "2026. dec. 6. 19:30");
    assert.equal(d.time(moment), "19:30");
});

test("a timestamp works like an ISO string", () => {
    assert.equal(
        datesFor("en").dateTime(Date.parse(moment)),
        "6 Dec 2026, 19:30",
    );
});

test("empty or invalid input gives an empty text", () => {
    const d = datesFor("en");
    for (const bad of [null, undefined, "", "not a date"]) {
        assert.equal(d.dateTime(bad), "");
        assert.equal(d.shortDate(bad), "");
    }
});
