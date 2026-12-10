// Run with: node --test tests/js
import assert from "node:assert/strict";
import { test } from "node:test";
import { pageTitle } from "../../resources/js/pageTitle.js";

test("the page comes first and the application name last", () => {
    assert.equal(
        pageTitle("Organized by me", "Campus Engage"),
        "Organized by me - Campus Engage",
    );
    assert.equal(
        pageTitle("SQL Joins Workshop", "Campus Engage"),
        "SQL Joins Workshop - Campus Engage",
    );
});

test("a page without a title is named by the application alone", () => {
    for (const none of ["", null, undefined]) {
        assert.equal(pageTitle(none, "Campus Engage"), "Campus Engage");
    }
});
