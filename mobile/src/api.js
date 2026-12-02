import axios from "axios";
import Constants from "expo-constants";

// Base URL comes from app.json → expo.extra.apiUrl (nginx public HTTPS endpoint); never hardcode.
export const api = axios.create({ baseURL: `${Constants.expoConfig?.extra?.apiUrl}/api`, timeout: 15000 });

// The API writes its error messages in the language the teacher chose (SetRequestLocale on
// the server). Arabic until i18n.js says otherwise, as the app itself starts in Arabic.
let locale = "ar";
api.defaults.headers.common["X-Locale"] = locale;
export const setApiLocale = (l) => {
  locale = l === "en" ? "en" : "ar";
  api.defaults.headers.common["X-Locale"] = locale;
};

export const setToken = (t) => {
  if (t) api.defaults.headers.common.Authorization = `Bearer ${t}`;
  else delete api.defaults.headers.common.Authorization;
};
export const hasToken = () => Boolean(api.defaults.headers.common.Authorization);

/**
 * What to do when the server says the session is over (expired token, a password changed
 * elsewhere, a suspended account). App.js points this at its sign-out; until then a 401 was
 * shown as an error on every screen and the teacher stayed "signed in" forever.
 */
let onUnauthorized = () => {};
export const setUnauthorizedHandler = (fn) => { onUnauthorized = fn; };

api.interceptors.response.use(
  (r) => r,
  (err) => {
    if (err.response?.status === 401 && err.config?.url !== "/auth/login" && hasToken()) onUnauthorized();
    return Promise.reject(err);
  }
);

/** The server's own message; when there is none (no connection, a page that is not JSON), the locale files'. */
export const errMsg = (e) => {
  const dict = locale === "ar" ? ar : en;
  if (!e?.response) return e?.request ? dict.error_network : dict.error;
  const d = e.response.data;
  if (!d || typeof d !== "object") return dict.error;
  return d.message || (d.errors && Object.values(d.errors).flat().join(" ")) || dict.error;
};
