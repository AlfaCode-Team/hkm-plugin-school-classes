import type { ReactNode } from "react";
import { router } from "@pageflow/react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Button } from "@ui/button";
import { Badge } from "@ui/badge";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@ui/table";
import { AlertTriangle, BookOpen } from "lucide-react";
import type {
  CataloguePageProps,
  NonCanonicalValue,
  RegisterRow,
  SelectedClass,
} from "../../lib/types";

/**
 * "Classes/Catalogue" — the class register.
 *
 * ──────────────────────────────────────────────────────────────────────────
 * THE CANONICAL SPELLING IS THE ROW, THE STORED ONE IS THE NOTE
 * ──────────────────────────────────────────────────────────────────────────
 *
 * A class is listed under its catalogue spelling. Where the database holds
 * another spelling, that spelling is printed beside it, because a grant or a
 * mark filed against the other one is invisible to every check that uses the
 * catalogue. The page makes that visible rather than quietly tidying it.
 *
 * READ-ONLY. The only thing a click does is change `?class=`, which the server
 * answers with that class's subjects. Nothing here writes a class.
 */
export default function ClassesCatalogue({ page }: CataloguePageProps) {
  useSetPageHeader(
    {
      title: "Classes et matières",
      description:
        "Les classes enregistrées par filière, avec l’orthographe du catalogue, et les matières de chaque classe.",
    },
    [],
  );

  const { catalogue, groups, nonCanonical, selected } = page;

  return (
    <div className="space-y-6">
      <section aria-label="Chiffres clés" className="grid grid-cols-2 gap-3 lg:grid-cols-3">
        <Kpi label="Classes du catalogue" value={catalogue.total} />
        <Kpi label="Classes enregistrées" value={catalogue.registered} />
        <Kpi label="Orthographes à corriger" value={nonCanonical.length} />
      </section>

      {nonCanonical.length > 0 && <SpellingWarning values={nonCanonical} />}

      {selected !== null && <SubjectPanel selected={selected} />}

      {groups.length === 0 ? (
        <p className="text-sm text-muted-foreground">
          Aucune classe n’est encore enregistrée dans cette école.
        </p>
      ) : (
        groups.map((group) => (
          <section key={group.label} aria-label={group.label} className="space-y-3">
            <h2 className="text-sm font-medium text-muted-foreground">{group.label}</h2>

            <ul className="space-y-3 md:hidden">
              {group.rows.map((row) => (
                <li key={row.id} className="space-y-2 rounded-md border p-3">
                  <RowSummary row={row} />
                  <SubjectsButton classLevel={row.classLevel} />
                </li>
              ))}
            </ul>

            <div className="hidden md:block">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Classe</TableHead>
                    <TableHead>Section</TableHead>
                    <TableHead>Enseignant enregistré</TableHead>
                    <TableHead className="w-0" />
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {group.rows.map((row) => (
                    <TableRow key={row.id}>
                      <TableCell>
                        <RowSummary row={row} />
                      </TableCell>
                      <TableCell>{row.section ?? "—"}</TableCell>
                      <TableCell>{row.teacherIds.length > 0 ? row.teacherIds.join(", ") : "—"}</TableCell>
                      <TableCell>
                        <SubjectsButton classLevel={row.classLevel} />
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          </section>
        ))
      )}
    </div>
  );
}

ClassesCatalogue.layout = (page: ReactNode) => <AdminLayout>{page}</AdminLayout>;

function Kpi({ label, value }: { label: string; value: number }) {
  return (
    <div role="group" aria-label={label} className="rounded-md border p-3">
      <div className="text-2xl font-semibold tabular-nums">{value}</div>
      <div className="text-xs text-muted-foreground">{label}</div>
    </div>
  );
}

/** The class name, its stored spelling when that differs, and its teachers. */
function RowSummary({ row }: { row: RegisterRow }) {
  return (
    <div className="space-y-1">
      <div className="font-medium">{row.classLevel}</div>
      {row.storedAs !== null && (
        <div className="text-xs text-muted-foreground">
          Saisi : <span className="font-mono">{row.storedAs}</span>
        </div>
      )}
      <div className="text-sm text-muted-foreground">
        Section {row.section ?? "—"}
        {row.teacherIds.length > 0 && <> · {row.teacherIds.join(", ")}</>}
      </div>
    </div>
  );
}

/** Asks for one class's subjects. The URL carries the choice, so it can be shared. */
function SubjectsButton({ classLevel }: { classLevel: string }) {
  return (
    <Button
      variant="outline"
      size="sm"
      onClick={() => router.get("/classes", { class: classLevel }, { preserveScroll: true })}
    >
      <BookOpen className="size-4" />
      Matières
    </Button>
  );
}

function SpellingWarning({ values }: { values: NonCanonicalValue[] }) {
  return (
    <section
      aria-label="Orthographes à corriger"
      className="space-y-2 rounded-md border border-destructive/40 p-4"
    >
      <h2 className="flex items-center gap-2 text-sm font-medium">
        <AlertTriangle className="size-4" />
        Des classes sont enregistrées avec une autre orthographe
      </h2>
      <p className="text-sm text-muted-foreground">
        Les contrôles d’accès et les lectures qui cherchent l’orthographe du catalogue ne voient pas
        ces valeurs.
      </p>
      <ul className="space-y-1 text-sm">
        {values.map((v) => (
          <li key={`${v.table}:${v.value}`} className="flex flex-wrap items-center gap-2">
            <Badge variant="secondary">{v.table}</Badge>
            <span className="font-mono">{v.value}</span>
            <span aria-hidden="true">→</span>
            {v.canonical !== null ? (
              <span className="font-mono">{v.canonical}</span>
            ) : (
              <span className="text-muted-foreground">aucune classe du catalogue</span>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

/** The subject tree of the class the URL asked for. */
function SubjectPanel({ selected }: { selected: SelectedClass }) {
  const heading = selected.classLevel ?? selected.requested;
  const respelt = selected.classLevel !== null && selected.classLevel !== selected.requested;

  return (
    <section aria-label="Matières de la classe" className="space-y-4 rounded-md border p-4">
      <header className="flex items-start justify-between gap-3">
        <div className="space-y-1">
          <h2 className="font-medium">{heading}</h2>
          {respelt && (
            <p className="text-xs text-muted-foreground">
              Demandée sous « {selected.requested} » — l’orthographe du catalogue est affichée.
            </p>
          )}
        </div>
        <Button
          variant="ghost"
          size="sm"
          onClick={() => router.get("/classes", {}, { preserveScroll: true })}
        >
          Fermer
        </Button>
      </header>

      {selected.classLevel === null ? (
        <p role="alert" className="text-sm">
          « {selected.requested} » ne correspond à aucune classe du catalogue.
        </p>
      ) : selected.subjects.length === 0 ? (
        <p className="text-sm text-muted-foreground">Aucune matière enregistrée pour cette classe.</p>
      ) : (
        selected.subjects.map((group) => (
          <div key={group.subjectId} className="space-y-2">
            <h3 className="text-sm font-medium">
              {group.title}
              {group.subtitle !== null && (
                <span className="font-normal text-muted-foreground"> — {group.subtitle}</span>
              )}
            </h3>
            <ul className="space-y-1 pl-4 text-sm">
              {group.subSubjects.map((sub) => (
                <li key={sub.id} className="flex flex-wrap justify-between gap-2">
                  <span>{sub.name}</span>
                  <span className="text-muted-foreground">
                    {sub.teacherIds.length > 0 ? sub.teacherIds.join(", ") : "Aucun enseignant assigné"}
                  </span>
                </li>
              ))}
            </ul>
          </div>
        ))
      )}
    </section>
  );
}
