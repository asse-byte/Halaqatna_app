import { render } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { LocaleProvider } from "../lib/i18n";
import { AuthProvider } from "../lib/auth";
import { api } from "../lib/api";

/** Renders inside the language provider only, for components that need no router or session. */
export const renderWithLocale = (ui) => render(<LocaleProvider>{ui}</LocaleProvider>);

/**
 * Renders the given routes as the app does (language, session, router), starting at `at`.
 * Each extra route prints its own name, so a test can see where the app navigated.
 */
export function renderApp(routes, at, landings = []) {
  return render(
    <LocaleProvider>
      <AuthProvider>
        <MemoryRouter initialEntries={[at]}>
          <Routes>
            {routes}
            {landings.map((p) => (
              <Route key={p} path={p} element={<div data-testid="landed">{p}</div>} />
            ))}
          </Routes>
        </MemoryRouter>
      </AuthProvider>
    </LocaleProvider>,
  );
}

/**
 * Replaces the network for the API client: `routes` maps "METHOD /path" to the JSON to
 * return, or to a function of the request config. A value with `status` >= 400 is a failure.
 */
export function fakeServer(routes) {
  const calls = [];
  api.defaults.adapter = async (config) => {
    const key = `${config.method.toUpperCase()} ${config.url}`;
    calls.push({ key, body: config.data ? JSON.parse(config.data) : undefined, config });
    let reply = routes[key];
    if (typeof reply === "function") reply = reply(config);
    if (reply === undefined) reply = { status: 404, data: { message: "Not found" } };
    if (reply instanceof Promise) reply = await reply;
    const { status = 200, data = reply } = reply.status ? reply : { data: reply };
    if (status >= 400) {
      const e = new Error(`HTTP ${status}`);
      e.config = config;
      e.response = { status, data, config, headers: {} };
      throw e;
    }
    return { data, status, statusText: "OK", headers: {}, config };
  };
  return calls;
}
