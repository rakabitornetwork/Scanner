@props(['title'])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · {{ config('app.name') }}</title>
<script src="https://cdn.jsdelivr.net/npm/@@tailwindcss/browser@4.3.5/dist/index.global.js" integrity="sha384-t+qLIxS5zM/KF99/doWY+dxTsavdvgayaZt8A9ntLsUjEkiXzYl5M3Ij8zVFPL9j" crossorigin="anonymous"></script>
<style type="text/tailwindcss">
    @theme {
        --color-canvas: #111214;
        --color-panel: #191a1d;
        --color-raised: #222327;
        --color-line: #2e2f35;
        --color-ink: #efefef;
        --color-muted: #a3a3ab;
        --color-accent: #338ced;
        --color-good: #0aac23;
        --color-critical: #dc3c3d;
        --color-high: #f18a59;
        --color-medium: #fbb315;
        --color-low: #338ced;
        --color-info: #8b8b94;
    }

    @layer base {
        [x-cloak] { display: none !important; }
        button, select { cursor: pointer; }
        .severity-bar { appearance: none; border: 0; overflow: hidden; border-radius: 0 4px 4px 0; background: transparent; --bar: var(--color-accent); }
        .severity-bar::-webkit-progress-bar { background: transparent; }
        .severity-bar::-webkit-progress-value { background: var(--bar); border-radius: 0 4px 4px 0; }
        .severity-bar::-moz-progress-bar { background: var(--bar); border-radius: 0 4px 4px 0; }
        .severity-critical { --bar: var(--color-critical); }
        .severity-high { --bar: var(--color-high); }
        .severity-medium { --bar: var(--color-medium); }
        .severity-info { --bar: var(--color-info); }
        .progress-track { border-radius: 4px; background: var(--color-raised); }
        :focus-visible { outline: 2px solid var(--color-accent); outline-offset: 2px; }
    }

    @utility input {
        @apply w-full rounded-md border border-line bg-canvas px-3 py-2 text-sm text-ink placeholder:text-muted/70;
    }

    @utility btn {
        @apply inline-flex items-center justify-center rounded-md border border-line bg-raised px-3 py-2 text-sm font-medium text-ink hover:border-muted disabled:opacity-50;
    }

    @utility btn-primary {
        @apply inline-flex items-center justify-center rounded-md bg-[#2370cd] px-3 py-2 text-sm font-medium text-white hover:bg-accent;
    }

    @utility btn-danger {
        @apply inline-flex items-center justify-center rounded-md border border-critical/60 px-3 py-2 text-sm font-medium text-ink hover:bg-critical/20;
    }

    @utility th {
        @apply px-4 py-2 text-left text-xs font-medium text-muted;
    }

    @utility td {
        @apply px-4 py-3 align-top;
    }

    @utility prose-remedy {
        @apply text-sm leading-relaxed;
        & h2, & h3 { @apply mt-5 mb-2 font-semibold first:mt-0; }
        & p { @apply my-2; }
        & ul { @apply my-2 list-disc pl-5; }
        & ol { @apply my-2 list-decimal pl-5; }
        & li { @apply my-1; }
        & a { @apply text-accent underline; }
        & code { @apply rounded bg-canvas px-1 py-0.5 font-mono text-xs; }
        & pre { @apply my-3 overflow-x-auto rounded-md border border-line bg-canvas p-3; }
        & pre code { @apply bg-transparent p-0; }
    }
</style>
