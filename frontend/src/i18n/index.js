import en from './en'
import fil from './fil'
import { useUi } from '@/stores/ui'

const dict = { en, fil }
export function useI18n() {
  const ui = useUi()
  const t = (key, vars = {}) => {
    let s = dict[ui.lang]?.[key] ?? en[key] ?? key
    for (const [k, v] of Object.entries(vars)) s = s.replace(`{${k}}`, v)
    return s
  }
  return { t, lang: () => ui.lang }
}
