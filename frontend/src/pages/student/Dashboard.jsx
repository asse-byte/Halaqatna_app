import { useEffect, useState } from "react";
import { toast } from "sonner";
import { BookOpen, CalendarCheck, CalendarDays, Repeat, Sparkles, TrendingUp } from "lucide-react";
import { api, errMsg } from "../../lib/api";
import { useT } from "../../lib/i18n";
import { useAuth } from "../../lib/auth";
import { Figures, MasteryGauge, MetricCard, PageTitle, TrendChart } from "../../components/ui-kit";
import { ForecastCard } from "../../components/ForecastCard";

/**
 * The student's own page.
 *
 * It answers three questions a child actually asks — how am I doing, am I getting better,
 * and when will I finish — and nothing else. The normalising constants, the weighted error
 * load and the model version were removed: they are working parts of the Analytics Engine
 * and the prediction service, and printing them here only made the page harder to read.
 * The four ranking criteria of FR11 live on the recognition board, where they belong.
 */
export default function Dashboard() {
  const { t } = useT();
  const { actor } = useAuth();
  const [m, setM] = useState(null);
  const [pred, setPred] = useState(null);
  const id = actor.student_id;

  useEffect(() => {
    api
      .get(`/students/${id}/metrics`)
      .then((r) => setM(r.data))
      .catch((e) => toast.error(errMsg(e)));
    api
      .get(`/students/${id}/prediction`)
      .then((r) => setPred(r.data))
      .catch(() => {});
  }, [id]);

  if (!m) return <div className="text-muted-foreground">{t("loading")}</div>;
  return (
    <div data-testid="student-dashboard">
      <PageTitle
        title={t("welcome", { name: actor.name })}
        subtitle={[actor.circle?.name, `${t("juz")} ${actor.current_juz}`].filter(Boolean).join(" · ")}
      />

      <Figures className="grid-cols-2 lg:grid-cols-4">
        <MasteryGauge value={m.mastery} className="col-span-2" />
        <MetricCard
          label={t("momentum")}
          value={m.momentum}
          unit={t("pages_per_week")}
          hint={t("momentum_hint")}
          compact
          icon={TrendingUp}
          testId="momentum-card"
        />
        <MetricCard
          label={t("consistency")}
          value={m.consistency}
          unit="%"
          hint={t("consistency_hint")}
          compact
          icon={Repeat}
          testId="consistency-card"
        />
        <MetricCard label={t("total_pages")} value={m.total_pages} icon={BookOpen} testId="total-pages-card" />
        <MetricCard label={t("sessions")} value={m.sessions_count} icon={CalendarDays} testId="sessions-count-card" />
        <MetricCard label={t("xp")} value={m.xp_total} accent icon={Sparkles} testId="xp-card" />
        <MetricCard
          label={t("attendance_rate")}
          value={Math.round((m.attendance_rate ?? 0) * 100)}
          unit="%"
          icon={CalendarCheck}
          testId="attendance-card"
        />
      </Figures>

      <div className="mt-6 grid gap-4 lg:grid-cols-[1fr_1.5fr]">
        <ForecastCard pred={pred} studentId={id} />
        <TrendChart trend={m.trend} summary={m.trend_summary} />
      </div>
    </div>
  );
}
