<template>
  <main class="flex min-h-dvh flex-col items-center justify-center gap-4 bg-bg px-6 text-ink">
    <h1 class="font-display text-display">Sorry, this page isn't available.</h1>
    <p>
      The link you followed may be broken, or the page may have been removed.
      <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
    </p>
  </main>
</template>
