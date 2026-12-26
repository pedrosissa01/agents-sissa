<script lang="ts">
import { defineComponent, h } from 'vue'

/**
 * Markdown de conteúdo gerado por IA. O HTML vem de renderMarkdown
 * (markdown-it com HTML desativado + DOMPurify com allowlist) — ver utils/markdown.ts.
 */
export default defineComponent({
  props: { source: { type: String, required: true } },
  setup(props) {
    const html = computed(() => renderMarkdown(props.source))
    return () => h('div', { class: 'md-content', innerHTML: html.value })
  },
})
</script>

<style>
.md-content { font-size: 14.5px; line-height: 1.45; overflow-wrap: anywhere; }
.md-content > * + * { margin-top: .5em; }
.md-content h1, .md-content h2, .md-content h3, .md-content h4 { font-weight: 600; color: var(--ui-text-highlighted); line-height: 1.3; }
.md-content h1 { font-size: 1.15em; } .md-content h2 { font-size: 1.08em; } .md-content h3, .md-content h4 { font-size: 1em; }
.md-content ul { list-style: disc; padding-left: 1.25em; } .md-content ol { list-style: decimal; padding-left: 1.4em; }
.md-content li + li { margin-top: .15em; }
.md-content a { color: var(--ui-primary); text-decoration: underline; text-underline-offset: 2px; }
.md-content blockquote { border-left: 3px solid var(--ui-border-accented); padding-left: .75em; color: var(--ui-text-muted); }
.md-content :not(pre) > code { font-family: var(--font-mono); font-size: .88em; background: var(--ui-bg-accented); padding: .1em .35em; border-radius: 4px; }
.md-content hr { border-color: var(--ui-border); }
.md-content table { border-collapse: collapse; font-size: .92em; display: block; overflow-x: auto; }
.md-content th, .md-content td { border: 1px solid var(--ui-border); padding: .3em .6em; text-align: left; }
.md-content th { background: var(--ui-bg-elevated); font-weight: 600; }
.md-code { position: relative; margin: .4em 0; border-radius: 8px; background: #1d1b1a; color: #e9e4dc; overflow-x: auto; font-size: 12.5px; line-height: 1.5; }
.md-code code { display: block; padding: .75em 1em; font-family: var(--font-mono); }
.md-code-lang { position: absolute; top: .35em; right: .6em; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: #a9a196; font-family: var(--font-sans); }
.md-code-lang:empty { display: none; }
/* Paleta de realce discreta, alinhada à marca */
.hljs-keyword, .hljs-selector-tag, .hljs-built_in { color: #e4b39d; }
.hljs-string, .hljs-attr, .hljs-template-variable { color: #b9cf9a; }
.hljs-number, .hljs-literal { color: #d99a80; }
.hljs-comment, .hljs-quote { color: #8a8279; font-style: italic; }
.hljs-title, .hljs-function .hljs-title, .hljs-class .hljs-title { color: #9ec0e0; }
.hljs-variable, .hljs-name, .hljs-tag { color: #f0c27b; }
.hljs-meta, .hljs-type { color: #c7a6d9; }
</style>
