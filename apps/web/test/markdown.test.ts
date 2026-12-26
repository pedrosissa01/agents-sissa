// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { renderMarkdown } from '../app/utils/markdown'

function dom(html: string): HTMLElement {
  const div = document.createElement('div')
  div.innerHTML = html
  return div
}

describe('renderMarkdown (conteúdo de IA não confiável)', () => {
  it('renderiza markdown e realça código', () => {
    const html = renderMarkdown('**Redis** e `Horizon`\n\n```php\n$x = 1;\n```')
    expect(html).toContain('<strong>Redis</strong>')
    expect(html).toContain('<code>Horizon</code>')
    expect(html).toContain('hljs-variable')
  })

  it('HTML bruto vira texto: nenhum elemento ou atributo perigoso é criado', () => {
    const el = dom(renderMarkdown('<script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:x">y</a>'))
    expect(el.querySelector('script, img, iframe, [onerror]')).toBeNull()
    expect(el.querySelector('a')).toBeNull()
    expect(el.textContent).toContain('<script>alert(1)</script>')
  })

  it('links javascript: não viram âncoras; links https recebem rel seguro', () => {
    const el = dom(renderMarkdown('[a](javascript:alert(1)) [b](https://sissa.studio)'))
    const anchors = [...el.querySelectorAll('a')]
    expect(anchors).toHaveLength(1)
    expect(anchors[0]!.getAttribute('href')).toBe('https://sissa.studio')
    expect(anchors[0]!.getAttribute('rel')).toBe('noopener noreferrer nofollow')
    expect(anchors[0]!.getAttribute('target')).toBe('_blank')
  })
})
