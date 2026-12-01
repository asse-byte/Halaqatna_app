import { useEffect, useState } from "react";
import { api } from "../../lib/api";
import { useT } from "../../lib/i18n";
import { useAuth } from "../../lib/auth";
import { PageTitle } from "../../components/ui-kit";
import { StarMark } from "../../components/Brand";

const CRITERIA = ["momentum", "precision", "consistency", "review_depth"];

/**
 * FR11 — four independent rankings, never combined.
 *
 * Each tab carries the line that explains what it ranks on, because the point of having
 * four is lost if a student cannot tell what they are being measured by: the one who is
 * slow but never absent tops attendance regularity, and the one who reviews thoroughly
 * tops review share, even when neither leads on pace.
 */
export default function Leaderboard() {
  const { t } = useT();
  const { actor } = useAuth();
  const [criterion, setCriterion] = useState("momentum");
  const [rows, setRows] = useState(null);
  const circleId = actor.circle_id;

  useEffect(() => {
    if (!circleId) return;
    setRows(null);
    api
      .get(`/circles/${circleId}/leaderboard`, { params: { criterion } })
      .then((r) => setRows(r.data.rows))
      .catch(() => setRows([]));
  }, [criterion, circleId]);

  const me = actor.type === "student" ? actor.student_id : null;
  const unit = {
    momentum: t("pages_per_week"),
    precision: "%",
    consistency: "%",
    review_depth: t("review_pages_unit"),
  }[criterion];
  const top = Math.max(0, ...(rows ?? []).map((r) => Number(r.value) || 0));

  return (
    <div>
      <PageTitle title={t("leaderboard_title")} subtitle={t("leaderboard_note")} />

      <div className="mb-3 flex gap-1 overflow-x-auto shadow-[inset_0_-1px_0_hsl(var(--border))]" role="tablist">
        {CRITERIA.map((c) => (
          <button
            key={c}
            role="tab"
            data-testid={`leaderboard-tab-${c}`}
            aria-selected={criterion === c}
            onClick={() => setCriterion(c)}
            className={`min-h-[44px] whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium transition-colors sm:min-h-0 ${criterion === c ? "border-primary font-semibold text-foreground" : "border-transparent text-muted-foreground hover:text-foreground"}`}
          >
            {t(c)}
          </button>
        ))}
      </div>
      <p className="mb-5 max-w-2xl text-xs leading-relaxed text-muted-foreground" data-testid="criterion-hint">
        {t(`${criterion}_hint`)}
      </p>

      <div className="panel divide-y divide-border/70 overflow-hidden rounded-lg" data-testid="leaderboard-list">
        {rows === null && <div className="p-6 text-sm text-muted-foreground">{t("loading")}</div>}
        {rows?.length === 0 && <div className="p-6 text-sm text-muted-foreground">{t("no_data")}</div>}
        {rows?.map((r) => (
          <LeaderRow key={r.student_id} row={r} unit={unit} top={top} isMe={me === r.student_id} />
        ))}
      </div>
    </div>
  );
}

/**
 * One place on the board. The bar shows the value against the leader's, so the distance
 * between places reads at a glance; the leader carries the gold star.
 */
function LeaderRow({ row, unit, top, isMe }) {
  const { t } = useT();
  const width = top > 0 ? (Number(row.value) / top) * 100 : 0;
  const bar = (
    <span className="block h-2 overflow-hidden rounded-full bg-muted">
      <span
        className={`block h-full rounded-full ${row.rank === 1 ? "bg-gold" : "bg-primary/70"}`}
        style={{ width: `${width}%` }}
      />
    </span>
  );
  const highlight = isMe
    ? "bg-primary/[0.05] before:absolute before:inset-y-0 before:start-0 before:w-[3px] before:bg-primary"
    : "";

  return (
    <div
      data-testid={`leaderboard-row-${row.rank}`}
      className={`relative grid grid-cols-[2.5rem_minmax(0,1fr)_auto] items-center gap-x-4 px-4 py-3 sm:grid-cols-[2.5rem_minmax(9rem,16rem)_minmax(0,1fr)_8rem] ${highlight}`}
    >
      <div
        className={`text-center font-display text-xl font-semibold tabular-nums ${row.rank <= 3 ? "text-foreground" : "text-muted-foreground"}`}
      >
        {row.rank === 1 ? <StarMark size={20} className="mx-auto text-gold" /> : row.rank}
      </div>
      <div className="min-w-0">
        <div className="truncate font-semibold">
          {row.name}
          {isMe && <span className="ms-2 text-xs font-medium text-primary">({t("you")})</span>}
        </div>
        <div className="mt-1.5 sm:hidden">{bar}</div>
      </div>
      <div className="hidden sm:block">{bar}</div>
      <div className="text-end text-lg font-semibold tabular-nums">
        {row.value}
        <span className="ms-1 text-xs font-normal text-muted-foreground">{unit}</span>
      </div>
    </div>
  );
}
