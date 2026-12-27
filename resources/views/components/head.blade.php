@props(['title'])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · {{ config('app.name') }}</title>
<script src="https://cdn.jsdelivr.net/npm/@@tailwindcss/browser@4.3.5/dist/index.global.js" integrity="sha384-t+qLIxS5zM/KF99/doWY+dxTsavdvgayaZt8A9ntLsUjEkiXzYl5M3Ij8zVFPL9j" crossorigin="anonymous"></script>
<style type="text/tailwindcss">
    /* Bright colours are reserved for meaning: score grades and severities. */
    @theme static {
        --color-canvas: #0b1213;
        --color-panel: #111b1c;
        --color-raised: #192627;
        --color-line: #263637;
        --color-ink: #f1f0e8;
        --color-muted: #9aaba9;
        --color-accent: #b4d3e6;
        --color-critical: #ea4e56;
        --color-high: #f28a55;
        --color-medium: #f2bb46;
        --color-low: #69a6ee;
        --color-info: #87979a;
        --color-grade-excellent: #35d08f;
        --color-grade-good: #a9d95f;
        --color-grade-fair: #f5c044;
        --color-grade-poor: #f5874f;
        --color-grade-bad: #f0525b;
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
        .severity-low { --bar: var(--color-low); }
        .severity-info { --bar: var(--color-info); }
        .grade-excellent { --grade: var(--color-grade-excellent); }
        .grade-good { --grade: var(--color-grade-good); }
        .grade-fair { --grade: var(--color-grade-fair); }
        .grade-poor { --grade: var(--color-grade-poor); }
        .grade-bad { --grade: var(--color-grade-bad); }
        .grade-none { --grade: var(--color-muted); }
        .progress-track { border-radius: 4px; background: var(--color-raised); }
        :focus-visible { outline: 2px solid var(--color-accent); outline-offset: 2px; }
    }

    @utility input {
        @apply min-h-11 w-full rounded-md border border-line bg-canvas px-3 py-2 text-base text-ink md:min-h-0 md:text-sm placeholder:text-muted/70;
    }

    @utility btn {
        @apply inline-flex min-h-11 items-center justify-center md:min-h-0 rounded-md border border-line bg-raised px-3 py-2 text-sm font-medium text-ink hover:border-muted disabled:opacity-50;
    }

    @utility btn-primary {
        @apply inline-flex min-h-11 items-center justify-center md:min-h-0 rounded-md bg-ink px-3 py-2 text-sm font-semibold text-canvas hover:bg-white;
    }

    @utility btn-danger {
        @apply inline-flex min-h-11 items-center justify-center md:min-h-0 rounded-md border border-critical/60 px-3 py-2 text-sm font-medium text-ink hover:bg-critical/20;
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
        @variant max-md { & pre { @apply break-words whitespace-pre-wrap; } }
    }

    /*
     * Tables become a list of cards on phones, so no column hides behind a sideways scroll.
     * Kept outside the cascade layers, because it has to win over the utilities on the cells.
     */
    @media (width < 48rem) {
        .table-stack { display: block; min-width: 0; }
        .table-stack thead { display: none; }
        .table-stack tbody { display: block; }
        .table-stack tr { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 0.375rem 1rem; padding: 0.875rem 1rem; }
        .table-stack tr::after { content: ''; flex: 1 0 100%; order: -2; margin-bottom: -0.375rem; }
        .table-stack td { display: block; min-width: 0; max-width: 100%; padding: 0; text-align: left; }
        .table-stack td[data-label]::before { content: attr(data-label); margin-right: 0.375rem; font: 0.75rem/1rem var(--font-sans); color: var(--color-muted); }
        .table-stack .stack-lead { flex: 1 1 0; order: -3; }
        .table-stack .stack-aside { flex: none; order: -2; }
        .table-stack .stack-wide { flex: 1 0 100%; order: -1; }
        .table-stack .stack-last { flex: 1 0 100%; order: 1; }
        .table-stack .stack-hidden { display: none; }
        .table-stack a { position: relative; z-index: 1; }
        .table-stack a.stack-link { position: static; }
        .table-stack a.stack-link::after { content: ''; position: absolute; inset: 0; }
    }
</style>
