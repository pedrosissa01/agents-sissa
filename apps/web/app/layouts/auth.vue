<template>
  <div class="min-h-dvh grid lg:grid-cols-2 bg-default">
    <aside class="hidden lg:flex flex-col justify-between p-12 bg-[var(--color-brand-graphite)] text-[var(--color-brand-offwhite)]">
      <img
        src="/brand/sissa-studio-logo.png"
        alt="Sissa Studio"
        class="size-14 rounded-lg"
      >
      <div class="max-w-md space-y-4">
        <p class="text-3xl font-semibold tracking-tight leading-tight">
          Sua equipe digital, em um só lugar.
        </p>
        <p class="text-[var(--color-brand-terracota-light)]/90 text-sm leading-relaxed">
          Central privada de agentes da Sissa Studio — tarefas, projetos, memória e
          ferramentas MCP com aprovação humana para o que importa.
        </p>
      </div>
      <p class="text-xs text-[var(--color-brand-offwhite)]/50">
        Uso interno · Sissa Studio
      </p>
    </aside>
    <main class="flex items-center justify-center p-6">
      <slot />
    </main>
  </div>
</template>
