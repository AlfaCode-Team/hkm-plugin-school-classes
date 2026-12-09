import type { ReactNode } from "react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Badge } from "@ui/badge";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@ui/table";
import { AlertTriangle } from "lucide-react";
import type { GrantedClass, GrantsPageProps, LegacyGrant } from "../../lib/types";

/**
 * "Classes/Grants" — who may teach which class.
 *
 * ──────────────────────────────────────────────────────────────────────────
 * READ-ONLY, AND THE SERVER DECIDES
 * ──────────────────────────────────────────────────────────────────────────
 *
 * This page carries no control that writes a grant. The port has no grant
 * writer, so there is nothing to protect with a role check here yet: when one
 * is ported, its endpoint must decide from the signed-in identity, never from
 * a flag this page posts. A grant is listed only if the authorisation check
 * would honour it, and the rest are listed apart, not hidden.
 */
export default function ClassesGrants({ page }: GrantsPageProps) {
  useSetPageHeader(
    {
      title: "Enseignants par classe",
      description:
        "Les enseignants habilités à traiter chaque classe. Lecture seule.",
    },
    [],
  );

  const { classes, legacy, totals } = page;

  return (
    <div className="space-y-6">
      <section aria-label="Chiffres clés" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Kpi label="Classes habilitées" value={totals.classes} />
        <Kpi label="Habilitations" value={totals.grants} />
        <Kpi label="Enseignants habilités" value={totals.teachers} />
        <Kpi label="Habilitations non reconnues" value={totals.legacyGrants} />
      </section>

      {legacy.length > 0 && <LegacyWarning grants={legacy} />}

      {classes.length === 0 ? (
        <p className="text-sm text-muted-foreground">
          Aucun enseignant n’est habilité à une classe pour l’instant.
        </p>
      ) : (
        <>
          <ul className="space-y-3 md:hidden">
            {classes.map((c) => (
              <li key={c.classLevel} className="space-y-1 rounded-md border p-3">
                <ClassSummary grant={c} />
                <div className="text-sm text-muted-foreground">
                  {c.track} · {c.teacherIds.join(", ")}
                </div>
              </li>
            ))}
          </ul>

          <div className="hidden md:block">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Classe</TableHead>
                  <TableHead>Filière</TableHead>
                  <TableHead>Enseignants habilités</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {classes.map((c) => (
                  <TableRow key={c.classLevel}>
                    <TableCell>
                      <ClassSummary grant={c} />
                    </TableCell>
                    <TableCell>{c.track}</TableCell>
                    <TableCell>{c.teacherIds.join(", ")}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        </>
      )}
    </div>
  );
}

ClassesGrants.layout = (page: ReactNode) => <AdminLayout>{page}</AdminLayout>;

function Kpi({ label, value }: { label: string; value: number }) {
  return (
    <div role="group" aria-label={label} className="rounded-md border p-3">
      <div className="text-2xl font-semibold tabular-nums">{value}</div>
      <div className="text-xs text-muted-foreground">{label}</div>
    </div>
  );
}

function ClassSummary({ grant }: { grant: GrantedClass }) {
  return (
    <div className="space-y-1">
      <div className="font-medium">{grant.classLevel}</div>
      {!grant.registered && (
        <Badge variant="outline">Aucune section enregistrée</Badge>
      )}
    </div>
  );
}

function LegacyWarning({ grants }: { grants: LegacyGrant[] }) {
  return (
    <section
      aria-label="Habilitations non reconnues"
      className="space-y-2 rounded-md border border-destructive/40 p-4"
    >
      <h2 className="flex items-center gap-2 text-sm font-medium">
        <AlertTriangle className="size-4" />
        Ces habilitations ne sont pas reconnues
      </h2>
      <p className="text-sm text-muted-foreground">
        Elles sont enregistrées sous une autre orthographe de la classe. L’accès n’est donc pas accordé
        tant qu’elles ne sont pas corrigées.
      </p>
      <ul className="space-y-1 text-sm">
        {grants.map((g) => (
          <li key={`${g.teacherId}:${g.stored}`} className="flex flex-wrap items-center gap-2">
            <span className="font-medium">{g.teacherId}</span>
            <span className="font-mono">{g.stored}</span>
            <span aria-hidden="true">→</span>
            {g.canonical !== null ? (
              <span className="font-mono">{g.canonical}</span>
            ) : (
              <span className="text-muted-foreground">aucune classe du catalogue</span>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}
