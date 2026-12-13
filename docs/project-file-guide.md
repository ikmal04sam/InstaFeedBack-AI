# InstaFeedback AI file guide

This project uses Laravel 12 and the official React starter kit with Inertia, TypeScript, and Ziggy. The [Laravel 12 application skeleton](https://github.com/laravel/laravel/tree/v12.0.0) and the [React starter kit v1.0.1](https://github.com/laravel/react-starter-kit/tree/v1.0.1) are the references for this guide. The first project commit already contains both starter files and essay features, so these categories describe file origin and purpose. The exact original starter-kit revision is unknown.

## Files open in the editor

| File | Origin | Purpose |
| --- | --- | --- |
| [`tsconfig.json`](../tsconfig.json) | React starter kit | TypeScript configuration for the React frontend, including aliases for `@/` and Ziggy. |
| [`routes/auth.php`](../routes/auth.php) | React starter kit | Routes for registration, login, logout, password reset and confirmation, and email verification. |
| [`resources/views/app.blade.php`](../resources/views/app.blade.php) | React starter kit | Blade template that loads Vite and hosts the Inertia app. |
| [`resources/js/app.tsx`](../resources/js/app.tsx) | React starter kit | React and Inertia entry point. Resolves page components and initializes the theme. |
| `AI FYP/check_dataset.py` | Outside the current checkout | Git history shows `AI FYP` was a link to a separate Git commit and was removed from this repo. The Python file is unavailable for inspection here. |

## Laravel 12 skeleton

| Area | Files and folders |
| --- | --- |
| Application startup | `artisan`, `public/index.php`, `bootstrap/app.php`, `bootstrap/providers.php`, `app/Providers/AppServiceProvider.php`. The React kit supplies the Inertia middleware setup inside `bootstrap/app.php`. |
| Routing and controllers | `routes/web.php`, `routes/console.php`, `app/Http/Controllers/Controller.php`. The project customizes `routes/web.php`. |
| App and infrastructure configuration | `config/app.php`, `auth.php`, `cache.php`, `database.php`, `filesystems.php`, `logging.php`, `mail.php`, `queue.php`, `services.php`, and `session.php` under `config/`. `config/services.php` contains project settings. |
| Users and database | `app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php`, and the three `database/migrations/0001_*.php` migrations for users, cache, and jobs. The project extends `User.php` with the essay relationship. |
| Repository and tooling | `.editorconfig`, `.gitattributes`, `.gitignore`, `.env.example`, `composer.json`, `package.json`, `vite.config.js`, and `phpunit.xml` are standard skeleton paths. Their contents can reflect the starter kit, install choices, and app configuration. |
| Public files and runtime directories | `public/.htaccess`, `public/favicon.ico`, `public/robots.txt`, and the `.gitignore` placeholders in `bootstrap/cache/`, `database/`, and `storage/`. |
| Test structure | `tests/TestCase.php` and `tests/{Feature,Unit}/ExampleTest.php`. `tests/Pest.php` belongs to the Pest test setup. |

## React starter kit

| Area | Files and folders |
| --- | --- |
| Laravel integration | `app/Http/Middleware/HandleInertiaRequests.php`, `resources/views/app.blade.php`, `resources/js/app.tsx`, and `resources/js/ssr.jsx`. |
| Authentication and settings | `routes/auth.php`, `routes/settings.php`, the `Auth/` and `Settings/` folders under `app/Http/Controllers/` and `app/Http/Requests/`, and the `auth/` and `settings/` pages under `resources/js/pages/`. |
| Shared frontend | The starter kit provides the basis for `resources/js/components/`, `layouts/`, `hooks/`, `lib/`, and `types/`, along with `resources/css/app.css`. The sidebar and simple auth layout have app-specific edits. |
| Frontend tooling | `tsconfig.json`, `components.json`, `eslint.config.js`, `.prettierrc`, and `.prettierignore`. The starter kit also configures the common `vite.config.js` and `package.json` paths for React and Inertia. |
| Feature tests | `tests/Feature/Auth/`, `tests/Feature/Settings/`, and `tests/Feature/DashboardTest.php`. |

## Files added for InstaFeedback AI

| File | Purpose |
| --- | --- |
| [`app/Http/Controllers/EssayController.php`](../app/Http/Controllers/EssayController.php) | Loads the dashboard, processes essay submissions, and prepares score and history data. |
| [`app/Models/Essay.php`](../app/Models/Essay.php) | Represents saved essays and feedback. |
| [`app/Services/EssayRubric.php`](../app/Services/EssayRubric.php) | Applies rubric rules and calculates scores. |
| [`app/Services/LanguageToolGrammarChecker.php`](../app/Services/LanguageToolGrammarChecker.php) | Retrieves grammar findings from LanguageTool. |
| [`app/Services/OllamaEssayEvaluator.php`](../app/Services/OllamaEssayEvaluator.php) | Requests and validates structured feedback from Ollama. |
| [`config/essay_rubric.php`](../config/essay_rubric.php) | Defines rubric components, descriptors, and scoring bands. |
| [`database/migrations/2026_06_05_000000_create_essays_table.php`](../database/migrations/2026_06_05_000000_create_essays_table.php) | Creates the essays table. |
| [`database/migrations/2026_11_09_144311_add_task_to_essays_table.php`](../database/migrations/2026_11_09_144311_add_task_to_essays_table.php) | Adds the essay question or task. |
| [`database/migrations/2026_11_10_000219_add_score_max_to_essays_table.php`](../database/migrations/2026_11_10_000219_add_score_max_to_essays_table.php) | Adds the maximum score used for each saved assessment. |
| [`resources/js/pages/homePage.tsx`](../resources/js/pages/homePage.tsx) | Public InstaFeedback AI landing page, used in place of the starter kit's `welcome` page. |
| `resources/assets/logo.png`, `resources/assets/logo.jpg` | Project logo images. The React pages and layouts reference the PNG. |
| [`tests/Feature/EssaySubmissionTest.php`](../tests/Feature/EssaySubmissionTest.php) | Tests essay submission, scoring, and failure handling. |
| `tests/Fixtures/languagetool-feedback.json`, `tests/Fixtures/ollama-feedback.json` | Sample responses used by the essay feature tests. |
| [`docs/ollama.md`](ollama.md), `docs/project-file-guide.md` | Integration setup and file inventory. |

## Starter files customized for this project

| File | Project change |
| --- | --- |
| [`routes/web.php`](../routes/web.php) | Serves `homePage` at `/`, loads the dashboard through `EssayController`, and adds `POST /essays`. |
| [`resources/js/pages/dashboard.tsx`](../resources/js/pages/dashboard.tsx) | Replaces the starter dashboard placeholders with essay review, feedback, progress, and history. |
| [`resources/js/components/app-sidebar.tsx`](../resources/js/components/app-sidebar.tsx) | Adds project branding and links to the essay dashboard sections. |
| [`resources/js/layouts/auth/auth-simple-layout.tsx`](../resources/js/layouts/auth/auth-simple-layout.tsx) | Uses the InstaFeedback AI logo on authentication pages. |
| [`app/Models/User.php`](../app/Models/User.php) | Adds the `essays()` relationship. |
| [`config/services.php`](../config/services.php), [`.env.example`](../.env.example) | Add Ollama and LanguageTool configuration. |
| [`vite.config.js`](../vite.config.js) | Sets a relative base path for frontend assets. |
| [`composer.json`](../composer.json) | Declares the project's PHP dependencies and tooling, including Doctrine DBAL and Laravel Boost. |

## Development tools and local files

- `boost.json`, `CLAUDE.md`, and `.claude/skills/` are Laravel Boost settings and coding-agent guidance. `.github/workflows/` contains the repository's lint and test workflows.
- `composer.lock` and `package-lock.json` record resolved dependency versions. `vendor/`, `node_modules/`, and `public/build/` hold installed dependencies and compiled frontend assets.
- `public/logo.svg` contains Laravel and React branding. The InstaFeedback AI pages use `resources/assets/logo.png` for project branding.
- `.env`, `.vscode/`, `database/database.sqlite`, and files under `bootstrap/cache/` and `storage/` include ignored local settings, data, caches, logs, and locally installed tools. The tracked `.gitignore` files under those runtime directories are skeleton placeholders.
