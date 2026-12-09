// Mirrors the arrays the read model sends. Every field here is one the page
// reads, and each is produced by ClassCataloguePage::toArray() or
// ClassGrantsPage::toArray(). A field added here that the server does not send
// gives the page `undefined` with no type error to warn it.

/** One registered (class, section) line. */
export interface RegisterRow {
  id: number;
  /** The catalogue spelling, or the stored value when it matches no class. */
  classLevel: string;
  /** The stored spelling, only when it differs from the catalogue one. */
  storedAs: string | null;
  section: string | null;
  /** Every registered teacher as stored. Two or more is an import defect. */
  teacherIds: string[];
}

/** A track (or "Hors catalogue") with its registered rows. */
export interface RegisterGroup {
  label: string;
  rows: RegisterRow[];
}

/** A stored class value that is not the catalogue spelling. */
export interface NonCanonicalValue {
  table: "classes" | "class_access" | "subjects" | (string & {});
  value: string;
  /** null when the value matches no catalogue class at all. */
  canonical: string | null;
}

/** A sub-subject: the unit a mark is filed against. */
export interface SubSubject {
  id: number;
  name: string;
  teacherIds: string[];
}

/** A subject group (the title over one or more sub-subjects). */
export interface SubjectGroup {
  subjectId: number;
  title: string;
  subtitle: string | null;
  subSubjects: SubSubject[];
}

/** The class the URL asked for, or null when none was asked for. */
export interface SelectedClass {
  /** As typed in the URL. */
  requested: string;
  /** The catalogue spelling, or null when the request matches no class. */
  classLevel: string | null;
  subjects: SubjectGroup[];
}

/** API/DTO/ClassCataloguePage.php — the class register. */
export interface CataloguePage {
  catalogue: { total: number; registered: number };
  groups: RegisterGroup[];
  nonCanonical: NonCanonicalValue[];
  selected: SelectedClass | null;
}

/** Props of component "Classes/Catalogue". */
export interface CataloguePageProps {
  page: CataloguePage;
}

/** One catalogue class a teacher may teach, with the teachers granted it. */
export interface GrantedClass {
  classLevel: string;
  track: string;
  /** False when no section of this class is registered in the school. */
  registered: boolean;
  teacherIds: string[];
}

/** A grant stored in a spelling mayTeachClass() cannot see. */
export interface LegacyGrant {
  teacherId: string;
  stored: string;
  canonical: string | null;
}

/** API/DTO/ClassGrantsPage.php — who may teach which class. */
export interface GrantsPage {
  classes: GrantedClass[];
  legacy: LegacyGrant[];
  totals: { classes: number; grants: number; teachers: number; legacyGrants: number };
}

/** Props of component "Classes/Grants". */
export interface GrantsPageProps {
  page: GrantsPage;
}
