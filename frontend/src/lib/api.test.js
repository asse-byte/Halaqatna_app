// The API client: what it adds to every request, and how it words a failed one.
import { afterEach, describe, expect, it } from "vitest";
import { api, errMsg, TOKEN_KEY } from "./api";
import ar from "../locales/ar.json";
import en from "../locales/en.json";

const original = api.defaults.adapter;
afterEach(() => {
  api.defaults.adapter = original;
});

/** Answers every request with `reply(config)` instead of going to the network. */
const answer = (reply) => {
  const seen = [];
  api.defaults.adapter = async (config) => {
    seen.push(config);
    return reply(config);
  };
  return seen;
};

const fail = (config, status, data) => {
  const e = new Error(`HTTP ${status}`);
  e.config = config;
  e.response = { status, data, config, headers: {} };
  throw e;
};

describe("request headers", () => {
  it("sends the token and the chosen language", async () => {
    localStorage.setItem(TOKEN_KEY, "abc");
    localStorage.setItem("halaqtna_locale", "en");
    const seen = answer((config) => ({ data: {}, status: 200, statusText: "OK", headers: {}, config }));
    await api.get("/circles");
    expect(seen[0].headers.Authorization).toBe("Bearer abc");
    expect(seen[0].headers["X-Locale"]).toBe("en");
  });

  it("sends no token when signed out, and Arabic by default", async () => {
    const seen = answer((config) => ({ data: {}, status: 200, statusText: "OK", headers: {}, config }));
    await api.get("/circles");
    expect(seen[0].headers.Authorization).toBeUndefined();
    expect(seen[0].headers["X-Locale"]).toBe("ar");
  });
});

describe("expired session", () => {
  it("drops the token when the start-up check answers 401", async () => {
    localStorage.setItem(TOKEN_KEY, "old");
    answer((config) => fail(config, 401, { message: "Unauthenticated." }));
    await expect(api.get("/auth/me")).rejects.toThrow();
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull();
  });

  it("keeps the user on the sign-in form when the password is wrong", async () => {
    localStorage.setItem(TOKEN_KEY, "still-here");
    answer((config) => fail(config, 401, { message: "Invalid credentials." }));
    await expect(api.post("/auth/login", {})).rejects.toThrow();
    expect(localStorage.getItem(TOKEN_KEY)).toBe("still-here");
  });
});

describe("errMsg", () => {
  it("shows the network message in the user's language when there is no answer", () => {
    expect(errMsg({ request: {} })).toBe(ar.error_network);
    localStorage.setItem("halaqtna_locale", "en");
    expect(errMsg({ request: {} })).toBe(en.error_network);
  });

  it("joins the validation errors the server returns", () => {
    const e = { response: { data: { errors: { email: ["a"], password: ["b", "c"] } } } };
    expect(errMsg(e)).toBe("a b c");
  });

  it("uses the server's message, else the fallback, else the generic text", () => {
    expect(errMsg({ response: { data: { message: "رسالة" } } })).toBe("رسالة");
    expect(errMsg({ response: { data: "<html>" } }, "fallback")).toBe("fallback");
    expect(errMsg({ response: { data: {} } })).toBe(ar.error);
  });
});
