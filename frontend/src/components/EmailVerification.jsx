import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { toast } from "sonner";
import { BadgeCheck, MailWarning, Send } from "lucide-react";
import { api, errMsg } from "../lib/api";
import { useAuth } from "../lib/auth";
import { useT } from "../lib/i18n";
import { btnGhost, btnPrimary, Field, inputCls } from "./ui-kit";

/** An e-mail address kept whole inside a right-to-left sentence (Unicode first-strong isolate). */
export const isolate = (s) => `⁨${s}⁩`;

/** Counts down the seconds until another code may be requested. */
export function useCountdown() {
  const [left, setLeft] = useState(0);
  useEffect(() => {
    if (left <= 0) return undefined;
    const id = setTimeout(() => setLeft((s) => s - 1), 1000);
    return () => clearTimeout(id);
  }, [left]);
  return [left, setLeft];
}

/** The API's answer, in the reader's language where the case is a known one (FR1a). */
export function codeError(t, err) {
  const status = err?.response?.status;
  if (status === 422 && err.response.data?.message?.startsWith("The code")) return t("code_invalid");
  if (status === 502) return t("mail_send_failed");
  if (status === 503) return t("mail_not_ready");
  if (status === 429) return t("wait_before_retry");
  return errMsg(err);
}

/**
 * FR1a — the "Confirm your e-mail" panel on My account.
 *
 * A well-formed address is not yet a working one. The holder proves it by typing back a
 * six-digit code sent to it, and only then can a forgotten password be recovered by e-mail.
 * The code always goes to the SAVED address, so the panel names that address and asks for
 * a correction to be saved first.
 */
export function EmailVerificationPanel({ email, verified, onVerified }) {
  const { t } = useT();
  const { updateActor } = useAuth();
  const [sent, setSent] = useState(null);
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [wait, setWait] = useCountdown();

  // A different saved address starts the panel over: a code sent to the old one is void.
  useEffect(() => {
    setSent(null);
    setCode("");
  }, [email]);

  const send = async () => {
    setBusy(true);
    try {
      const { data } = await api.post("/me/email/send-code");
      setSent(data);
      setWait(60);
      toast.success(t("email_code_sent", { email: isolate(data.email), minutes: data.expires_in_minutes }));
    } catch (err) {
      toast.error(codeError(t, err));
    } finally {
      setBusy(false);
    }
  };

  const confirm = async (e) => {
    e.preventDefault();
    setBusy(true);
    try {
      const { data } = await api.post("/me/email/verify", { code: code.trim() });
      updateActor({ email_verified: true });
      onVerified?.(data);
      toast.success(t("email_confirmed_toast"));
    } catch (err) {
      toast.error(codeError(t, err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="panel mt-5 space-y-4 rounded-lg p-5" data-testid="email-verification">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="panel-title">{t("email_verify_title")}</h2>
        {verified ? (
          <span
            className="inline-flex items-center gap-1.5 rounded-full bg-success/10 px-2.5 py-1 text-xs font-semibold text-success"
            data-testid="email-verified-badge"
          >
            <BadgeCheck size={14} />
            {t("email_verified_badge")}
          </span>
        ) : (
          <span
            className="inline-flex items-center gap-1.5 rounded-full bg-gold/15 px-2.5 py-1 text-xs font-semibold text-gold-ink"
            data-testid="email-unverified-badge"
          >
            <MailWarning size={14} />
            {t("email_unverified_badge")}
          </span>
        )}
      </div>

      {verified ? (
        <p className="text-sm leading-relaxed text-muted-foreground">
          {t("email_verified_text", { email: isolate(email) })}
        </p>
      ) : (
        <>
          <p className="text-sm leading-relaxed text-muted-foreground">
            {t("email_unverified_text", { email: isolate(email) })}
          </p>
          {sent && (
            <form onSubmit={confirm} className="flex flex-wrap items-end gap-3" data-testid="email-code-form">
              <div className="w-40">
                <Field label={t("code_label")}>
                  <input
                    data-testid="email-code-input"
                    className={`${inputCls} text-center font-mono tracking-[0.3em]`}
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    dir="ltr"
                    value={code}
                    onChange={(e) => setCode(e.target.value.replace(/\D/g, ""))}
                    required
                  />
                </Field>
              </div>
              <button className={btnPrimary} disabled={busy || code.length !== 6} data-testid="email-code-confirm">
                <BadgeCheck size={15} />
                {t("email_confirm")}
              </button>
            </form>
          )}
          <div className="flex justify-end">
            <button
              type="button"
              onClick={send}
              disabled={busy || wait > 0}
              className={sent ? btnGhost : btnPrimary}
              data-testid="email-send-code"
            >
              <Send size={15} className="rtl:-scale-x-100" />
              {wait > 0 ? t("forgot_resend_in", { s: wait }) : sent ? t("forgot_resend") : t("forgot_send")}
            </button>
          </div>
        </>
      )}
    </section>
  );
}

/** A slim reminder above every staff page until the e-mail is confirmed. */
export function EmailVerificationBanner({ accountPath }) {
  const { t } = useT();
  const { actor } = useAuth();
  if (!actor || actor.type !== "staff" || actor.email_verified !== false || !accountPath) return null;
  return (
    <div
      className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gold/40 bg-gold/10 px-4 py-3 text-sm"
      data-testid="email-verification-banner"
    >
      <span className="flex items-center gap-2">
        <MailWarning size={16} className="shrink-0 text-gold-ink" />
        {t("email_banner")}
      </span>
      <Link to={accountPath} className="font-semibold text-primary underline-offset-4 hover:underline">
        {t("email_banner_action")}
      </Link>
    </div>
  );
}
