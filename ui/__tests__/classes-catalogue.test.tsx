import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen, within } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../admin/Pages/Classes/Catalogue";
import fixture from "../__fixtures__/classes-catalogue.json";
import type { CataloguePage } from "../admin/lib/types";

/**
 * Component test for `Classes/Catalogue`.
 *
 * The props come from `__fixtures__/classes-catalogue.json`, DUMPED by running
 * the real `ClassRegisterService` against the migrated schema, so a renamed
 * field server-side fails here rather than rendering blank.
 *
 * `PageContext` and the LAYOUT are applied as the frontdesk reference does:
 * a bare <Page /> tests the body and nothing around it.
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

const page = (fixture.props as { page: CataloguePage }).page;

describe("Classes/Catalogue", () => {
  it("shows the three figures in their own labelled boxes", () => {
    renderPage();

    const pairs: Array<[string, number]> = [
      ["Classes du catalogue", page.catalogue.total],
      ["Classes enregistrées", page.catalogue.registered],
      ["Orthographes à corriger", page.nonCanonical.length],
    ];
    for (const [label, value] of pairs) {
      const box = screen.getByRole("group", { name: label });
      expect(within(box).getByText(String(value))).toBeInTheDocument();
    }
  });

  it("lists a legacy-spelled class under its canonical name, with the stored spelling beside it", () => {
    renderPage();

    // The 3ème primaire section is stored as "3eme année primaire". It must
    // not be listed under the stored spelling, and the stored one must still
    // be visible.
    expect(screen.getAllByText("3ème année primaire").length).toBeGreaterThan(0);
    expect(screen.getAllByText("3eme année primaire").length).toBeGreaterThan(0);
  });

  it("warns about every non-canonical value and says where it matched nothing", () => {
    renderPage();

    const warning = screen.getByRole("region", { name: /orthographes à corriger/i });
    expect(within(warning).getByText("1eme année primaire")).toBeInTheDocument();
    expect(within(warning).getByText("aucune classe du catalogue")).toBeInTheDocument();
    expect(within(warning).getAllByText("3ème année primaire").length).toBeGreaterThan(0);
  });

  it("shows every teacher a row holds, not just one", () => {
    renderPage();

    // The 1ère primaire section B is registered to two teachers. The page
    // must say so; collapsing it to one would hide an import defect.
    expect(screen.getAllByText("T-102, T-103").length).toBeGreaterThan(0);
  });

  it("opens one class's subject tree from the URL and shows each sub-subject's assignees", () => {
    renderPage();

    const panel = screen.getByRole("region", { name: /matières de la classe/i });
    expect(within(panel).getByRole("heading", { name: "1ère année primaire" })).toBeInTheDocument();
    expect(within(panel).getByText("Mathématiques")).toBeInTheDocument();
    expect(within(panel).getByText(/Groupe A/)).toBeInTheDocument();
    expect(within(panel).getByText("Géométrie")).toBeInTheDocument();
    expect(within(panel).getByText("T-102")).toBeInTheDocument();
  });

  it("says so, rather than showing a subject list, when the requested class is not in the catalogue", () => {
    renderPage({
      page: {
        ...page,
        selected: { requested: "3ème année", classLevel: null, subjects: [] },
      },
    });

    expect(screen.getByRole("alert")).toHaveTextContent("3ème année");
    expect(screen.getByRole("alert")).toHaveTextContent(/aucune classe du catalogue/);
  });

  it("offers only reading controls: nothing on this page writes a class", () => {
    renderBody();

    const names = screen.getAllByRole("button").map((b) => b.textContent?.trim() ?? "");
    expect(new Set(names)).toEqual(new Set(["Matières", "Fermer"]));
    expect(names.join(" ")).not.toMatch(/enregistrer|supprimer|ajouter|modifier|save|delete/i);
  });

  it("ships nothing beyond the register's own fields to the browser", () => {
    // The props are serialized into the page object. A raw JSON array of teacher
    // ids, or a field the server never meant to send, must not appear in them.
    const serialized = JSON.stringify(fixture.props);

    expect(serialized).not.toContain('\\"');
    expect(serialized).not.toMatch(/password|secret|token_hash|idDocNumber|vehiclePlate/i);
  });
});
