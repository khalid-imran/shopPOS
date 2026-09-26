import { createI18n } from 'vue-i18n';
import { storage } from '@/utils/device';

// One file per module and language; each exports an object namespaced by module.
const modules = import.meta.glob('./{en,bn}/*.js', { eager: true });

const messages = { en: {}, bn: {} };
for (const [path, mod] of Object.entries(modules)) {
    const [, lang, name] = path.match(/\.\/(en|bn)\/(\w+)\.js$/);
    messages[lang][name] = mod.default;
}

export const i18n = createI18n({
    legacy: false,
    locale: storage.get('sk_locale', 'en'),
    fallbackLocale: 'en',
    messages,
    missingWarn: false,
    fallbackWarn: false,
});

export function setLocale(locale) {
    i18n.global.locale.value = locale;
    storage.set('sk_locale', locale);
    document.documentElement.lang = locale;
}

document.documentElement.lang = i18n.global.locale.value;
