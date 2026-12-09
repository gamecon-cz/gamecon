import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { denČasAktivityText } from "./aktivity";

const aktivita = (od: string, konec: string) =>
  ({ cas: { od: Date.parse(od), do: Date.parse(konec) } });

// GameCon je v Praze: kolo turnaje má pražský den a čas, ať se návštěvník dívá odkudkoli
describe.each(["America/Los_Angeles", "Asia/Kolkata", "Asia/Tokyo", "UTC"])(
  "den a čas aktivity (termín kola v nastavení týmu) v zóně prohlížeče %s",
  (zóna) => {
    const původníZóna = process.env.TZ;
    beforeEach(() => { process.env.TZ = zóna; });
    afterEach(() => { process.env.TZ = původníZóna; });

    it("zóna prohlížeče je opravdu jiná, test by jinak nic nehlídal", () => {
      const očekávanéHodiny = { "America/Los_Angeles": 3, "Asia/Kolkata": 15, "Asia/Tokyo": 19, UTC: 10 }[zóna];
      expect(new Date("2026-07-17T10:00:00Z").getHours()).toBe(očekávanéHodiny);
    });

    it("ukazuje pražský čas", () => {
      // pátek 10:00–13:30 v Praze (letní čas, UTC+2)
      expect(denČasAktivityText(aktivita("2026-07-17T08:00:00Z", "2026-07-17T11:30:00Z"), "cs")).toBe("pá 10:00–13:30");
      expect(denČasAktivityText(aktivita("2026-07-17T08:00:00Z", "2026-07-17T11:30:00Z"), "en")).toBe("Fri 10:00–13:30");
      // jednociferná hodina se zarovnává nezlomitelnou mezerou
      expect(denČasAktivityText(aktivita("2026-07-17T07:00:00Z", "2026-07-17T09:05:00Z"), "cs")).toBe("pá \u00a09:00–11:05");
    });

    it("kolo přes půlnoc patří k pražskému dni začátku", () => {
      // pátek 22:00 až sobota 1:00 v Praze; v Tokiu začíná až v sobotu, v Los Angeles celé v pátek odpoledne
      expect(denČasAktivityText(aktivita("2026-07-17T20:00:00Z", "2026-07-17T23:00:00Z"), "cs")).toBe("pá 22:00–\u00a01:00");
    });

    it("kolo po půlnoci se počítá k předchozímu programovému dni", () => {
      // sobota 0:30–2:00 v Praze je ještě páteční program (denAktivity)
      expect(denČasAktivityText(aktivita("2026-07-17T22:30:00Z", "2026-07-18T00:00:00Z"), "cs")).toBe("pá \u00a00:30–\u00a02:00");
    });
  },
);
