---
name: MDAPPS - Malolos Diocesan Association of Parish Prex Secretariat
description: A professional, high-fidelity PHP/MySQL membership management and attendance suite.
colors:
  primary: "#4f46e5"
  secondary: "#6c757d"
  success: "#198754"
  danger: "#dc3545"
  light: "#f8f9fa"
  dark: "#212529"
  neutral-bg: "#ffffff"
  indigo-50: "#eef2ff"
typography:
  display:
    fontFamily: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", "Liberation Sans", sans-serif
    fontSize: 2.5rem
    fontWeight: 700
  body:
    fontFamily: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", "Liberation Sans", sans-serif
    fontSize: 1rem
    fontWeight: 400
    lineHeight: 1.5
rounded:
  sm: "0.25rem"
  md: "0.375rem"
  lg: "0.5rem"
  xl: "1rem" # rounded-4
  pill: 50rem
spacing:
  3: 1rem
  4: 1.5rem
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.neutral-bg}"
    rounded: "{rounded.pill}"
    padding: 0.5rem 1.5rem
---

# Design System: MDAPPS - Malolos Diocesan Association of Parish Prex Secretariat

## 1. Overview

**Creative North Star: "The Parish Office"**

This design system translates the organized, purposeful atmosphere of a physical parish office into a digital interface. The aesthetic philosophy is rooted in **Quiet Professionalism**: the design serves the user's workflow without calling attention to itself. It is a tool, not a centerpiece.

The interface prioritizes clarity and efficiency, ensuring that church staff and volunteers can manage complex data with confidence and ease. It intentionally rejects flashy trends in favor of a timeless, clean, and maintainable structure built on the robust foundation of Bootstrap.

**Key Characteristics:**
- **Clarity-driven**: Layouts are structured and intuitive.
- **Efficient**: Components are standardized and interactions are predictable.
- **Trustworthy**: The aesthetic is clean, stable, and professional.
- **Maintainable**: Based on a widely-used framework to ensure long-term consistency.

## 2. Colors

The palette is restrained, using a single primary accent, **Indigo**, for key actions and highlights. This is supported by standard functional colors and a clean, neutral background.

### Primary
- **Indigo** (`#4f46e5`): Used for primary buttons, active navigation states, and important highlights. It conveys stability and purpose.

### Functional
- **Success** (`#198754`): Used for confirmation messages and successful operations.
- **Danger** (`#dc3545`): Reserved for warnings, errors, and destructive actions.
- **Secondary** (`#6c757d`): Used for secondary buttons and non-critical information.

### Neutral
- **Neutral BG** (`#ffffff`): The standard background for all pages, providing a bright and clean canvas.
- **Light** (`#f8f9fa`): Used for the sidebar background and other subtle background differentiations.
- **Dark** (`#212529`): The primary text color.

### Named Rules
**The One Voice Rule.** The primary Indigo accent is used on ≤10% of any given screen. Its rarity is the point. The majority of the interface should be neutral.

## 3. Typography

The system uses a standard, highly-legible sans-serif font stack native to the user's operating system. This ensures fast performance and a familiar feel. The hierarchy is clear and functional, with font weight being the primary tool for emphasis.

**Body Font:** System UI Sans-Serif (`system-ui, -apple-system, ...`)

### Hierarchy
- **Display** (700, 2.5rem): Used for main page titles (`h2`).
- **Headline** (700, 1.75rem): Used for major section headings (`h4`).
- **Title** (700, 1.25rem): Used for card titles and modal titles (`h5`, `h6`).
- **Body** (400, 1rem, 1.5 line-height): The default for all paragraph text. Max line length is around 75ch.
- **Label** (700, 0.875rem, uppercase): Used for badges and small labels.

## 4. Elevation

The system embraces a **Clean & Bordered** philosophy. Depth is conveyed subtly, primarily through clean component borders and soft, diffused shadows that lift interactive elements on hover. It does not rely on heavy, persistent shadows for its structure.

### Shadow Vocabulary
- **Standard** (`0 .5rem 1rem rgba(0,0,0,.15)`): Used on cards and interactive elements on hover to provide feedback.
- **Component** (`0 .125rem .25rem rgba(0,0,0,.075)`): The default `shadow-sm` for resting cards and components.
- **Modal** (`0 .5rem 1rem rgba(0,0,0,.5)`): A heavier `shadow-lg` to make modals stand out from the page content.

### Named Rules
**The Flat-By-Default Rule.** Surfaces are flat at rest. Shadows primarily appear as a response to user interaction (hover, focus) to provide clean, clear feedback.

## 5. Components

Components are based on Bootstrap 5, customized for a cleaner and more professional feel.

### Buttons
- **Shape:** Pill-shaped (`rounded-pill`) for primary actions, standard rounding for others.
- **Primary:** Solid Indigo background with white text.
- **Hover / Focus:** A subtle lift and darkening of the background color.

### Cards / Containers
- **Corner Style:** Generously rounded (`rounded-4`, equivalent to `1rem`).
- **Background:** `bg-white` for main content cards.
- **Shadow Strategy:** A subtle `shadow-sm` at rest, with a more pronounced shadow on hover.
- **Border:** `border-0`. Structure is defined by shadow and spacing, not lines.

### Inputs / Fields
- **Style:** Standard Bootstrap inputs with default borders and backgrounds.
- **Focus:** A subtle glow using a blue box-shadow.

### Modals
- **Style:** `border-0` with `rounded-4` corners and a `shadow-lg` to separate them from the background.

## 6. Do's and Don'ts

These rules enforce the "Quiet Professionalism" principle.

### Do:
- **Do** use Bootstrap utility classes for consistency in spacing and layout.
- **Do** rely on the Indigo primary color for all primary calls to action.
- **Do** use `showSystemNotice()` for all user notifications.

### Don't:
- **Don't** use overly colorful or visually "loud" designs. Stick to the defined palette.
- **Don't** use heavy animations. Transitions should be subtle and fast.
- **Don't** use large, heavy fonts for non-essential information. Let typography create a clear hierarchy.
- **Don't** use native JavaScript `alert()` or `confirm()` boxes.
