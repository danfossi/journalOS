<?php

/**
 * @var \App\Models\Journal|null $journal
 * @var \Illuminate\View\ComponentSlot $slot
 * @var string|null $title
 */
?>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    @include('components.meta', ['title' => $title ?? null])

    <script>
      (function () {
        var serverTheme = @json(auth()->user()?->theme ?? 'system');
        var stored = null;
        try {
          stored = window.localStorage.getItem('journalos_theme');
        } catch (e) {}
        var pref = serverTheme || stored || 'system';
        if (pref !== 'light' && pref !== 'dark' && pref !== 'system') {
          pref = 'system';
        }
        try {
          window.localStorage.setItem('journalos_theme', pref);
        } catch (e) {}
        var apply = function (mode) {
          var isDark = mode === 'dark' || (mode === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
          document.documentElement.classList.toggle('dark', isDark);
          document.documentElement.dataset.theme = mode;
        };
        apply(pref);
        if (window.matchMedia) {
          window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
            if (document.documentElement.dataset.theme === 'system') {
              apply('system');
            }
          });
        }
        window.applyJournalosTheme = function (mode) {
          try {
            window.localStorage.setItem('journalos_theme', mode);
          } catch (e) {}
          apply(mode);
        };
      })();
    </script>

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-rich-text::styles theme="richtextlaravel" data-turbo-track="false" />
  </head>
  <body class="flex min-h-screen flex-col font-sans text-sm text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
    <x-header :journal="$journal" />

    <main class="flex flex-1 flex-col px-2 py-px">
      <div class="mx-auto flex w-full grow flex-col items-stretch rounded-lg bg-gray-50 shadow-xs ring-1 ring-[#E6E7E9] dark:bg-gray-950 dark:ring-gray-800">
        {{ $slot }}
      </div>
    </main>

    <x-footer />

    <x-toaster />
  </body>
</html>
