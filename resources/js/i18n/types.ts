import type enUS from '../../../lang/en-US/frontend.json'

type EnUSSchema = typeof enUS

declare module 'vue-i18n' {
  export interface DefineLocaleMessage extends EnUSSchema {}
}
