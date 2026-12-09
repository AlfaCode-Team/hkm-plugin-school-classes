// Public barrel for the school-classes UI — reachable from any surface as
// `@school-classes` once `hkm ui sync` has federated it.
//
// The PAGES are deliberately not exported: the admin surface globs
// `plugins/*/admin/Pages/**/*.tsx` and resolves them by component key, so an
// export here would be a second way to reach the same component. Only the
// prop types are published, so a sibling surface can name them.
export * from "./admin/lib/types";
