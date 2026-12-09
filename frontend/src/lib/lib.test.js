// Pure unit tests: helpers that take values and return values, with no React and no network.
import { describe, expect, it } from "vitest";
import { formatDate, longDate, toLocalDate } from "./dates";
import { bandFor } from "./mastery";
import { fillTemplate, toWhatsAppNumber } from "./whatsapp";
import { recitedRanges, surahStatuses } from "./juzProgress";
import { surahsInJuz } from "./surahs";

describe("dates", () => {
  it("writes a Date in local time, not UTC", () => {
    // 00:30 local time is still the previous day in UTC east of Greenwich.
    expect(toLocalDate(new Date(2026, 2, 5, 0, 30))).toBe("2026-03-05");
  });

  it("leaves a bare date as it is and marks a missing one", () => {
    expect(formatDate("2026-12-02")).toBe("2026-12-02");
    expect(formatDate(null)).toBe("—");
    expect(formatDate("not a date")).toBe("not a date");
  });

  it("writes a long date in English and in Arabic with Western digits", () => {
    expect(longDate("2027-03-12", "en")).toBe("12 March 2027");
    const ar = longDate("2027-03-12", "ar");
    expect(ar).toContain("2027");
    expect(ar).toContain("12");
    expect(ar).toMatch(/مارس/);
  });
});

describe("mastery band", () => {
  it("cuts the scale at the same points as the server (90, 75, 50)", () => {
    expect(bandFor(null)).toBe("NO_DATA");
    expect(bandFor(90)).toBe("EXCELLENT");
    expect(bandFor(89.9)).toBe("STRONG");
    expect(bandFor(75)).toBe("STRONG");
    expect(bandFor(50)).toBe("DEVELOPING");
    expect(bandFor(49.9)).toBe("NEEDS_WORK");
    expect(bandFor(0)).toBe("NEEDS_WORK");
  });
});

describe("guardian's WhatsApp number", () => {
  it("turns Saudi numbers into international form", () => {
    expect(toWhatsAppNumber("0551234567")).toBe("966551234567");
    expect(toWhatsAppNumber("551234567")).toBe("966551234567");
    expect(toWhatsAppNumber("+966 55 123 4567")).toBe("966551234567");
    expect(toWhatsAppNumber("00201001234567")).toBe("201001234567");
  });

  it("refuses an empty or too short number", () => {
    expect(toWhatsAppNumber("")).toBeNull();
    expect(toWhatsAppNumber("12345")).toBeNull();
  });

  it("fills every placeholder of the message", () => {
    expect(fillTemplate("{name}: {link} ({name})", { name: "Ali", link: "https://x" })).toBe("Ali: https://x (Ali)");
  });
});

describe("Juz progress", () => {
  const juz30 = surahsInJuz(30);

  it("counts only the sessions the student attended", () => {
    const ranges = recitedRanges([
      { attendance_status: "P", surah_from: 114, ayah_from: 1, ayah_to: 6 },
      { attendance_status: "A", surah_from: 113, ayah_from: 1, ayah_to: 5 },
    ]);
    expect(ranges.has(114)).toBe(true);
    expect(ranges.has(113)).toBe(false);
  });

  it("marks a Surah mastered only when all of its ayahs are covered", () => {
    const ranges = recitedRanges([
      { attendance_status: "P", surah_from: 114, ayah_from: 1, ayah_to: 6 },
      { attendance_status: "L", surah_from: 113, ayah_from: 1, ayah_to: 3 },
    ]);
    const rows = surahStatuses(30, "IN_PROGRESS", ranges);
    expect(rows.find((s) => s.surah === 114).status).toBe("MASTERED");
    expect(rows.find((s) => s.surah === 113).status).toBe("IN_PROGRESS");
    expect(rows.find((s) => s.surah === 78).status).toBe("LOCKED");
    expect(rows).toHaveLength(juz30.length);
  });

  it("treats every Surah of a completed Juz as mastered", () => {
    const rows = surahStatuses(30, "MASTERED", new Map());
    expect(rows.every((s) => s.status === "MASTERED")).toBe(true);
  });
});
