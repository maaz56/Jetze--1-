import test from "node:test";
import assert from "node:assert/strict";
import { formatRoomNames } from "../../resources/js/lib/hotelRoomName.js";

test("shows every room name in order, even when the names are identical", () => {
    assert.equal(
        formatRoomNames(["Superior Room, 1 King Bed", "Superior Room, 1 King Bed"]),
        "Room 1: Superior Room, 1 King Bed + Room 2: Superior Room, 1 King Bed",
    );
    assert.equal(formatRoomNames(["Deluxe King", "Superior Twin"]), "Room 1: Deluxe King + Room 2: Superior Twin");
});

test("keeps a single room name unchanged and falls back when missing", () => {
    assert.equal(formatRoomNames(["Standard Double"]), "Standard Double");
    assert.equal(formatRoomNames("Standard Double"), "Standard Double");
    assert.equal(formatRoomNames([], "Standard Room"), "Standard Room");
    assert.equal(formatRoomNames(undefined, "Room option"), "Room option");
});
