declare module '#app' {
  interface PageMeta {
    /** Rota acessível sem autenticação. */
    public?: boolean
    /** Rótulo adicional no breadcrumb (ex.: nome do registro). */
    breadcrumb?: string
    /** Conteúdo ocupa todo o painel, sem padding nem scroll próprios (ex.: chat). */
    fullBleed?: boolean
  }
}

export {}
