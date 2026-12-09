// Page integration tests: a whole page with the language, the session and the router around
// it, and a fake server in place of the API, driven the way a user drives it.
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { Route } from "react-router-dom";
import StaffLogin from "./StaffLogin";
import StudentLogin from "./StudentLogin";
import { Protected } from "../lib/auth";
import { api, TOKEN_KEY } from "../lib/api";
import { fakeServer, renderApp } from "../test/render";

const toastError = vi.hoisted(() => vi.fn());
vi.mock("sonner", () => ({ toast: { error: toastError, success: vi.fn() }, Toaster: () => null }));

const original = api.defaults.adapter;
beforeEach(() => toastError.mockReset());
afterEach(() => {
  api.defaults.adapter = original;
});

describe("staff sign-in page", () => {
  const routes = <Route path="/login" element={<StaffLogin />} />;

  it("signs a teacher in and opens the teacher's home", async () => {
    const calls = fakeServer({
      "POST /auth/login": { token: "t-1", user: { id: 3, role: "TEACHER", name: "Ahmad" } },
    });
    renderApp(routes, "/login", ["/teacher", "/circle", "/admin"]);
    const user = userEvent.setup();
    await user.type(screen.getByTestId("login-email-input"), "teacher@halaqtna.sa");
    await user.type(screen.getByTestId("login-password-input"), "secret-pass");
    await user.click(screen.getByTestId("login-submit-button"));

    expect(await screen.findByTestId("landed")).toHaveTextContent("/teacher");
    expect(calls.find((c) => c.key === "POST /auth/login").body).toEqual({
      email: "teacher@halaqtna.sa",
      password: "secret-pass",
    });
    expect(localStorage.getItem(TOKEN_KEY)).toBe("t-1");
  });

  it("opens each role's own home", async () => {
    fakeServer({ "POST /auth/login": { token: "t-2", user: { id: 1, role: "CIRCLE_ADMIN" } } });
    renderApp(routes, "/login", ["/teacher", "/circle", "/admin"]);
    const user = userEvent.setup();
    await user.type(screen.getByTestId("login-email-input"), "a@b.sa");
    await user.type(screen.getByTestId("login-password-input"), "x");
    await user.click(screen.getByTestId("login-submit-button"));
    expect(await screen.findByTestId("landed")).toHaveTextContent("/circle");
  });

  it("stays on the form and shows the server's message when the password is wrong", async () => {
    fakeServer({ "POST /auth/login": { status: 422, data: { message: "بيانات الدخول غير صحيحة." } } });
    renderApp(routes, "/login", ["/teacher"]);
    const user = userEvent.setup();
    await user.type(screen.getByTestId("login-email-input"), "a@b.sa");
    await user.type(screen.getByTestId("login-password-input"), "wrong");
    await user.click(screen.getByTestId("login-submit-button"));

    await waitFor(() => expect(toastError).toHaveBeenCalledWith("بيانات الدخول غير صحيحة."));
    expect(screen.queryByTestId("landed")).toBeNull();
    expect(screen.getByTestId("login-submit-button")).toBeEnabled();
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull();
  });
});

describe("student sign-in page", () => {
  const routes = <Route path="/student-login" element={<StudentLogin />} />;

  it("cleans the access code and accepts it only when it is complete", async () => {
    renderApp(routes, "/student-login");
    const user = userEvent.setup();
    const input = screen.getByTestId("student-code-input");
    await user.type(input, "nur-48");
    expect(input).toHaveValue("NUR48");
    expect(screen.getByTestId("student-login-submit-button")).toBeDisabled();
    await user.type(input, "2");
    expect(screen.getByTestId("student-login-submit-button")).toBeEnabled();
  });

  it("signs the student in with the code and opens their page", async () => {
    const calls = fakeServer({
      "POST /auth/student-login": { token: "s-1", student: { id: 9, full_name: "Yusuf" } },
    });
    renderApp(routes, "/student-login", ["/student"]);
    const user = userEvent.setup();
    await user.type(screen.getByTestId("student-code-input"), "NUR482");
    await user.click(screen.getByTestId("student-login-submit-button"));
    expect(await screen.findByTestId("landed")).toHaveTextContent("/student");
    expect(calls[0].body).toEqual({ access_code: "NUR482" });
  });
});

describe("protected routes", () => {
  const routes = (
    <Route
      path="/teacher"
      element={
        <Protected roles={["TEACHER"]}>
          <div data-testid="teacher-page" />
        </Protected>
      }
    />
  );

  it("sends a visitor with no session to the sign-in page", async () => {
    renderApp(routes, "/teacher", ["/login"]);
    expect(await screen.findByTestId("landed")).toHaveTextContent("/login");
    expect(screen.queryByTestId("teacher-page")).toBeNull();
  });

  it("waits for the session check before deciding", async () => {
    localStorage.setItem(TOKEN_KEY, "t");
    let release;
    fakeServer({ "GET /auth/me": () => new Promise((r) => (release = r)) });
    renderApp(routes, "/teacher", ["/login"]);
    expect(screen.getByTestId("auth-loading")).toBeInTheDocument();
    await waitFor(() => expect(release).toBeTypeOf("function"));
    release({ type: "staff", user: { role: "TEACHER" } });
    expect(await screen.findByTestId("teacher-page")).toBeInTheDocument();
  });

  it("sends a student who opens a teacher's address back to their own page", async () => {
    localStorage.setItem(TOKEN_KEY, "s");
    fakeServer({ "GET /auth/me": { type: "student", student: { id: 9 } } });
    renderApp(routes, "/teacher", ["/student", "/login"]);
    expect(await screen.findByTestId("landed")).toHaveTextContent("/student");
    expect(screen.queryByTestId("teacher-page")).toBeNull();
  });
});
