import { useState } from "react";
import { MessageCircle, ShieldCheck, Users } from "lucide-react";
import { useT } from "../lib/i18n";
import { SUPPORT_CONTACTS } from "../lib/support";
import { openWhatsApp } from "../lib/whatsapp";
import { Modal } from "./ui-kit";

/**
 * "Forgot your password?" on the staff sign-in page.
 *
 * The page does not know yet who is asking, so the dialog asks: a Circle Supervisor messages
 * the Halaqtna team on WhatsApp (the chat opens with the message already written), and a
 * teacher is sent to the supervisor of their circle, who can set a new password for them.
 */
export function ForgotPassword({ email }) {
  const { t, locale } = useT();
  const [open, setOpen] = useState(false);

  const message = [t("forgot_message"), email && t("forgot_message_email", { email })].filter(Boolean).join("\n");

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        data-testid="forgot-password-button"
        className="text-[13px] font-medium text-primary underline-offset-4 hover:underline"
      >
        {t("forgot_password")}
      </button>

      <Modal open={open} onClose={() => setOpen(false)} title={t("forgot_title")}>
        <div className="space-y-5" data-testid="forgot-password-dialog">
          <section>
            <h4 className="flex items-center gap-2 font-semibold">
              <ShieldCheck size={16} className="text-primary" />
              {t("forgot_supervisor")}
            </h4>
            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">{t("forgot_supervisor_hint")}</p>
            <div className="mt-3 grid gap-2">
              {SUPPORT_CONTACTS.map((c) => (
                <button
                  key={c.phone}
                  type="button"
                  onClick={() => openWhatsApp(c.phone, message)}
                  data-testid={`whatsapp-${c.phone}`}
                  className="flex items-center justify-between gap-3 rounded-lg bg-success px-4 py-3 text-start text-sm font-semibold text-white transition-opacity hover:opacity-90 dark:text-background"
                >
                  <span className="flex items-center gap-2">
                    <MessageCircle size={17} />
                    {c.name[locale] ?? c.name.en}
                  </span>
                  <span className="text-xs font-normal opacity-90" dir="ltr">
                    +{c.phone.slice(2)}
                  </span>
                </button>
              ))}
            </div>
          </section>

          <section className="border-t border-border pt-5">
            <h4 className="flex items-center gap-2 font-semibold">
              <Users size={16} className="text-primary" />
              {t("forgot_teacher")}
            </h4>
            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
              {t("forgot_teacher_hint", { page: t("nav_roster") })}
            </p>
          </section>
        </div>
      </Modal>
    </>
  );
}
