// Component tests: one component rendered on its own, with the props a page would give it.
import { describe, expect, it } from "vitest";
import { screen } from "@testing-library/react";
import { ForecastCard } from "./ForecastCard";
import { MetricPanel } from "./MetricPanel";
import { MasteryGauge } from "./ui-kit";
import { renderWithLocale } from "../test/render";
import ar from "../locales/ar.json";

const forecast = (assumptions, prediction = { predicted_completion_date: "2027-03-12" }) => ({
  prediction,
  assumptions: { current_juz: 30, juz: 30, recorded_pace: 4, paces: {}, ...assumptions },
});

describe("ForecastCard (FR10)", () => {
  it("prints the date, the days left and the Juz it covers", () => {
    renderWithLocale(<ForecastCard pred={forecast({ days_left: 95 })} />);
    expect(screen.getByTestId("forecast-date")).toHaveAttribute("title", "2027-03-12");
    expect(screen.getByText(ar.forecast_eta.replace("{days}", "95"))).toBeInTheDocument();
    expect(screen.getByTestId("forecast-caveat")).toHaveTextContent(ar.forecast_covers.replace("{juz}", "30"));
  });

  it("does not print a date when there is no measurable pace", () => {
    renderWithLocale(<ForecastCard pred={forecast({ no_estimate: true })} />);
    expect(screen.queryByTestId("forecast-date")).toBeNull();
    expect(screen.getByTestId("forecast-none")).toHaveTextContent(ar.forecast_none);
  });

  it("says so when the expected date has gone by", () => {
    renderWithLocale(<ForecastCard pred={forecast({ date_passed: true, days_left: 0 })} />);
    expect(screen.queryByTestId("forecast-date")).toBeNull();
    expect(screen.getByTestId("forecast-passed")).toHaveTextContent(ar.forecast_passed);
  });

  it("hides the days line when no days are left", () => {
    renderWithLocale(<ForecastCard pred={forecast({ days_left: 0 })} />);
    expect(screen.getByTestId("forecast-date")).toBeInTheDocument();
    expect(screen.queryByText(ar.forecast_eta.replace("{days}", "0"))).toBeNull();
  });

  it("warns that the forecast may be out of date when the service is down (UC13)", () => {
    renderWithLocale(<ForecastCard pred={{ ...forecast({ days_left: 10 }), stale: true }} />);
    expect(screen.getByTestId("forecast-stale-notice")).toBeInTheDocument();
  });
});

describe("MasteryGauge", () => {
  it("shows the score and its band", () => {
    renderWithLocale(<MasteryGauge value={82} />);
    expect(screen.getByTestId("mastery-score-card")).toHaveTextContent("82");
    expect(screen.getByTestId("mastery-band")).toHaveTextContent(ar.band_STRONG);
  });

  it("shows a dash and no band before the first session", () => {
    renderWithLocale(<MasteryGauge value={null} />);
    expect(screen.getByTestId("mastery-score-card")).toHaveTextContent("—");
    expect(screen.getByTestId("mastery-band")).toHaveTextContent(ar.band_NO_DATA);
  });
});

describe("MetricPanel (FR7, FR8)", () => {
  const metrics = {
    sessions_count: 12,
    mastery: 91,
    momentum: 3.5,
    precision: 88,
    consistency: 75,
    review_depth: 6,
    total_pages: 40,
    attendance_rate: 0.9,
  };

  it("shows every measured quality", () => {
    renderWithLocale(<MetricPanel m={metrics} />);
    expect(screen.getByTestId("momentum-card")).toHaveTextContent("3.5");
    expect(screen.getByTestId("precision-card")).toHaveTextContent("88");
    expect(screen.getByTestId("attendance-card")).toHaveTextContent("90");
    expect(screen.queryByTestId("new-student-notice")).toBeNull();
  });

  it("explains a new student instead of printing zeros", () => {
    renderWithLocale(<MetricPanel m={{ ...metrics, sessions_count: 0, momentum: 0, attendance_rate: 0 }} />);
    expect(screen.getByTestId("new-student-notice")).toHaveTextContent(ar.new_student_notice);
    expect(screen.getByTestId("momentum-card")).not.toHaveTextContent("0");
  });
});
