/**
 * Inscreve um handler em um evento do canal privado do usuário
 * (App.Models.User.{id}) e remove apenas esse handler ao desmontar.
 */
export function useUserChannel<T>(event: string, handler: (payload: T) => void) {
  const { user } = useAuth()
  const realtime = useRealtime()
  let channel: string | null = null

  onMounted(() => {
    const echo = realtime.connect()
    if (!echo || !user.value) return
    channel = `App.Models.User.${user.value.id}`
    echo.private(channel).listen(`.${event}`, handler)
  })

  onBeforeUnmount(() => {
    if (channel) realtime.echo?.private(channel).stopListening(`.${event}`, handler)
  })
}
