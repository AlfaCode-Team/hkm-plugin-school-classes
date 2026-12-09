import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen, within } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../admin/Pages/Classes/Grants";
import fixture from "../__fixtures__/classes-grants.json";
import type { GrantsPage } from "../admin/lib/types";

/**
 * Component test for `Classes/Grants`.
 *
 * Props are DUMPED from the real `ClassRegisterService::grantsPage()` against
 * the migrated schema. This page is an authorisation surface, so the test
 * checks the claim the page makes: the legacy grants are listed apart, and the
 * page offers no control that could write a grant.
 */
function renderBody(overrides: Record<string, unknown> = {}) {
  const props = { ...(fixture.props as Record<string, unknown>), ...overrides };
  return render(
    <PageContext.Provider value={{ ...fixture, props } as never}>{createElement(Page as never, props as never)}</PageContext.Provider>,
  );
}

function renderPage(overrides: Record<string, unknown> = {}) {
  const props = { ...(fixture.props as Record<string, unknown>), ...overrides };
  const child = createElement(Page as never, props as never);
  // `ReactElement`, not `JSX.Element`: React 19 has no global JSX namespace.
  const layout = (Page as unknown as { layout?: (node: unknown) => ReactElement }).layout;
  const tree = typeof layout === "function" ? layout(child) : <AdminLayout>{child}</AdminLayout>;

  return render(
    <PageContext.Provider value={{ ...fixture, props } as never}>{tree}</PageContext.Provider>,
  );
}

const page = (fixture.props as { page: GrantsPage }).page;

describe("Classes/Grants", () => {
  it("shows the four totals in their own labelled boxes", () => {
    renderPage();

    const pairs: Array<[string, number]> = [
      ["Classes habilitées", page.totals.classes],
      ["Habilitations", page.totals.grants],
      ["Enseignants habilités", page.totals.teachers],
      ["Habilitations non reconnues", page.totals.legacyGrants],
    ];
    for (const [label, value] of pairs) {
      const box = screen.getByRole("group", { name: label });
      expect(within(box).getByText(String(value))).toBeInTheDocument();
    }
  });

  it("lists each class with the teachers granted it", () => {
    renderPage();

    // Each class renders in the card list and the table, hence getAll.
    expect(screen.getAllByText("1ère année primaire").length).toBeGreaterThan(0);
    expect(screen.getAllByText("797803, T-101").length).toBeGreaterThan(0);
  });

  it("marks a class granted but never registered, so the grant is not read as live", () => {
    renderPage();

    expect(screen.getAllByText("Aucune section enregistrée").length).toBeGreaterThan(0);
  });

  it("lists every legacy-spelled grant apart, with the spelling it should have", () => {
    renderPage();

    const warning = screen.getByRole("region", { name: /habilitations non reconnues/i });
    expect(within(warning).getByText("T-103")).toBeInTheDocument();
    expect(within(warning).getByText("1eme année primaire")).toBeInTheDocument();
    expect(within(warning).getByText("aucune classe du catalogue")).toBeInTheDocument();
    expect(within(warning).getByText("T-106")).toBeInTheDocument();
    expect(within(warning).getByText("1ère année primaire")).toBeInTheDocument();
  });

  it("offers no control at all: a read-only page has nothing to post a grant with", () => {
    renderBody();

    expect(screen.queryAllByRole("button")).toHaveLength(0);
    expect(screen.queryAllByRole("checkbox")).toHaveLength(0);
    expect(screen.queryAllByRole("switch")).toHaveLength(0);
  });

  it("says so when no grant is stored at all", () => {
    renderPage({ page: { classes: [], legacy: [], totals: { classes: 0, grants: 0, teachers: 0, legacyGrants: 0 } } });

    expect(screen.getByText(/aucun enseignant n’est habilité/i)).toBeInTheDocument();
  });

  it("ships only the teacher and class fields to the browser", () => {
    const serialized = JSON.stringify(fixture.props);

    expect(serialized).not.toMatch(/password|secret|token_hash|idDocNumber|vehiclePlate/i);
  });
});
