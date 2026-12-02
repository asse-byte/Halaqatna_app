import { useState } from "react";
import { createPortal } from "react-dom";
import { toast } from "sonner";
import { Info, KeyRound, Send } from "lucide-react";
import { api } from "../lib/api";
import { useT } from "../lib/i18n";
import { codeError, isolate, useCountdown } from "./EmailVerification";
import { btnGhost, btnPrimary, Field, inputCls, Modal } from "./ui-kit";

/**
 * "Forgot your password?" on the staff sign-in page — FR1a.
 *
 * Two steps in one dialog. First the address: the dialog says, before anything is sent,
 * that the code goes ONLY to the e-mail registered on the account and only if it was
 * confirmed on My account, so nobody waits for a message to an address the system never
 * mails. Then the six-digit code from that e-mail and the new password.
 *
 * The server's answer to step one is the same whether or not the address has an account
 * (§5.1), so the second step is worded "if this is your confirmed e-mail".
 *
 * The link sits inside the sign-in form, and a form may not hold another form. The dialog is
 * therefore rendered into <body>, and its submits stop there: React passes events up its own
 * tree, through the portal, so without stopPropagation() they would also sign in.
 */
export function ForgotPassword({ email: typedEmail, onReset }) {
  const { t } = useT();
  const [open, setOpen] = useState(false);
  const [step, setStep] = useState("email");
  const [email, setEmail] = useState("");
  const [minutes, setMinutes] = useState(15);
  const [form, setForm] = useState({ code: "", password: "", password_confirmation: "" });
  const [busy, setBusy] = useState(false);
  const [wait, setWait] = useCountdown();

  const start = () => {
    setEmail(typedEmail || "");
    setStep("email");
    setForm({ code: "", password: "", password_confirmation: "" });
    setOpen(true);
  };

  const requestCode = async (e) => {
    e?.preventDefault();
    e?.stopPropagation();
    setBusy(true);
    try {
      const { data } = await api.post("/auth/password/forgot", { email: email.trim() });
      setMinutes(data.expires_in_minutes || 15);
      setStep("code");
      setWait(60);
    } catch (err) {
      toast.error(codeError(t, err));
    } finally {
      setBusy(false);
    }
  };

  const reset = async (e) => {
    e.preventDefault();
    e.stopPropagation();
    if (form.password !== form.password_confirmation) return toast.error(t("passwords_do_not_match"));
    setBusy(true);
    try {
      await api.post("/auth/password/reset", { email: email.trim(), ...form, code: form.code.trim() });
      toast.success(t("forgot_done"));
      setOpen(false);
      onReset?.(email.trim());
    } catch (err) {
      toast.error(codeError(t, err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <button
        type="button"
        onClick={start}
        data-testid="forgot-password-button"
        className="text-[13px] font-medium text-primary underline-offset-4 hover:underline"
      >
        {t("forgot_password")}
      </button>

      {createPortal(
        <Modal open={open} onClose={() => setOpen(false)} title={t("forgot_title")}>
          <div className="space-y-4" data-testid="forgot-password-dialog">
            {step === "email" ? (
              <form onSubmit={requestCode} className="space-y-4">
                <div
                  className="rounded-lg border border-primary/25 bg-primary/[0.05] p-4 text-sm leading-relaxed"
                  data-testid="forgot-notice"
                >
                  <div className="mb-1.5 flex items-center gap-2 font-semibold">
                    <Info size={16} className="shrink-0 text-primary" />
                    {t("forgot_notice_title")}
                  </div>
                  <p>{t("forgot_notice")}</p>
                  <p className="mt-2 text-muted-foreground">{t("forgot_notice_verified")}</p>
                </div>
                <Field label={t("forgot_email_label")}>
                  <input
                    data-testid="forgot-email-input"
                    className={inputCls}
                    type="email"
                    autoComplete="username"
                    dir="ltr"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    required
                  />
                </Field>
                <button className={`${btnPrimary} w-full`} disabled={busy} data-testid="forgot-send">
                  <Send size={15} className="rtl:-scale-x-100" />
                  {busy ? t("forgot_sending") : t("forgot_send")}
                </button>
              </form>
            ) : (
              <form onSubmit={reset} className="space-y-4" data-testid="forgot-reset-form">
                <p className="rounded-lg bg-muted/60 p-3 text-sm leading-relaxed" data-testid="forgot-sent">
                  {t("forgot_sent", { email: isolate(email.trim()), minutes })}
                </p>
                <Field label={t("code_label")}>
                  <input
                    data-testid="forgot-code-input"
                    className={`${inputCls} text-center font-mono tracking-[0.3em]`}
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    dir="ltr"
                    value={form.code}
                    onChange={(e) => setForm({ ...form, code: e.target.value.replace(/\D/g, "") })}
                    required
                  />
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                  <Field label={t("new_password")} hint={t("password_min_hint")}>
                    <input
                      data-testid="forgot-new-password"
                      className={inputCls}
                      type="password"
                      autoComplete="new-password"
                      dir="ltr"
                      minLength={8}
                      maxLength={72}
                      value={form.password}
                      onChange={(e) => setForm({ ...form, password: e.target.value })}
                      required
                    />
                  </Field>
                  <Field label={t("confirm_password")}>
                    <input
                      data-testid="forgot-confirm-password"
                      className={inputCls}
                      type="password"
                      autoComplete="new-password"
                      dir="ltr"
                      minLength={8}
                      maxLength={72}
                      value={form.password_confirmation}
                      onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })}
                      required
                    />
                  </Field>
                </div>
                <button
                  className={`${btnPrimary} w-full`}
                  disabled={busy || form.code.length !== 6}
                  data-testid="forgot-submit"
                >
                  <KeyRound size={15} />
                  {t("forgot_submit")}
                </button>
                <div className="flex flex-wrap justify-between gap-2">
                  <button
                    type="button"
                    className={btnGhost}
                    onClick={() => setStep("email")}
                    data-testid="forgot-other-email"
                  >
                    {t("forgot_other_email")}
                  </button>
                  <button
                    type="button"
                    className={btnGhost}
                    onClick={() => requestCode()}
                    disabled={busy || wait > 0}
                    data-testid="forgot-resend"
                  >
                    {wait > 0 ? t("forgot_resend_in", { s: wait }) : t("forgot_resend")}
                  </button>
                </div>
              </form>
            )}
          </div>
        </Modal>,
        document.body,
      )}
    </>
  );
}
