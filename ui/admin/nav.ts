import { BookMarked } from "lucide-react";
import { registerFeature, registerModule } from "@pageflow/admin";

/**
 * The class register and the teacher-to-class grants in the admin sidebar.
 *
 * Registered as a FEATURE as well as a module, so a school that runs without
 * the class catalogue can switch the section off rather than show pages that
 * have nothing to list.
 */
registerFeature({
  id: "school-classes",
  label: "Classes",
  description: "Les classes du catalogue, leurs matières, et qui peut enseigner quelle classe",
});

registerModule({
  id: "school-classes",
  sectionLabel: "Classes",
  order: 85,
  features: ["school-classes"],
  items: [
    {
      id: "school-classes",
      label: "Classes",
      icon: BookMarked,
      path: "/classes",
      parentPath: "/classes",
      children: [
        { id: "school-classes-register", label: "Classes et matières", path: "/classes" },
        { id: "school-classes-grants", label: "Enseignants par classe", path: "/classes/grants" },
      ],
    },
  ],
});
