/*
 * The words of the interface, in English and Brazilian Portuguese. No library: the product has one screen's worth of text,
 * so a typed dictionary and one reactive language are enough, and a missing key in either language is a type error.
 * (The message a person writes is never translated: it can be in any language and is read aloud as it is.)
 */
import { ref } from 'vue'

export type Lang = 'en' | 'pt'

const en = {
  // the write screen
  // what the product is, in one breath: the first thing on the first screen (#70)
  pitch: "Write it. We scream it. It burns after it's heard.",
  replyNote: "This makes a new link to send back. The reply won't go back on its own.",
  tagline: 'The link works once. It expires in 7 days.',
  to: 'To',
  toPlaceholder: 'anyone (optional)',
  toLabel: 'Recipient name, optional',
  messagePlaceholder: 'Say it loud.',
  replyPlaceholder: 'Scream it back.',
  messageLabel: 'Your message, up to 140 characters',
  writtenToBeScreamed: 'Written to be screamed',
  seal: 'Seal it',
  sealing: 'Sealing...',
  sealingWait: 'Making the scream. This takes a few seconds.',
  // the share screen
  yourLink: 'Your one-time link',
  sealed: 'Sealed. It works once.',
  sealedExpires: 'It expires in 7 days.',
  sealedHint: 'Opening it yourself will burn it.',
  whatsapp: 'WhatsApp',
  sharedOnWhatsapp: 'Send on WhatsApp (opens in a new tab)',
  share: 'Share',
  copyLink: 'Copy link',
  copied: 'Copied',
  writeAnother: 'Write another',
  for: 'For',
  shareText: 'Someone sent you something.',
  // the open screen
  opening: 'Opening...',
  loadingScreen: 'Loading...',
  couldNotCheck: "Couldn't check this howler.",
  tryAgain: 'Try again',
  someoneSent: 'Someone sent you something',
  openLabel: 'Open the howler. It can only be opened once.',
  forName: 'For {name}.',
  tapTheSeal: 'Tap the seal.',
  loudSound: 'Loud sound.',
  // ready-made notes by occasion (offered while the note is empty)
  suggest_friend_label: 'Chase a friend',
  suggest_friend_text: 'YOU STILL OWE ME THAT MONEY! I HAVE BEEN VERY PATIENT AND I AM DONE BEING PATIENT!',
  suggest_birthday_label: 'Birthday',
  suggest_birthday_text: 'HAPPY BIRTHDAY! ANOTHER YEAR OLDER AND STILL NOT SMARTER! I LOVE YOU ANYWAY!',
  suggest_scold_label: 'Loving scolding',
  suggest_scold_text: 'I WORRY ABOUT YOU, YOU KNOW! EAT SOMETHING, DRINK WATER AND GO TO SLEEP, NOW!',
  suggest_wakeup_label: 'Wake-up call',
  suggest_wakeup_text: 'WAKE UP TO LIFE! YOUR DREAMS ARE NOT GOING TO CHASE THEMSELVES! GET UP!',
  suggest_congrats_label: 'Big congrats',
  suggest_congrats_text: 'CONGRATULATIONS!!! I AM SO PROUD I COULD SCREAM, AND LOOK, I AM SCREAMING!',
  suggest_dinner_label: 'Dinner time',
  suggest_dinner_text: 'DINNER IS READY! IT HAS BEEN READY FOR AN HOUR! COME HERE BEFORE IT GETS COLD!',
  suggestionsLabel: 'Not sure what to say? Start from one',
  hearExample: 'Hear an example',
  closeExample: 'Close the example',
  exampleDone: 'The example is over.',
  exampleMessage: 'WHO ATE THE LAST SLICE OF CAKE?! I SAW THE CRUMBS! COME HERE, RIGHT NOW!',
  turnDown: 'Turn the volume down first, or mute it.',
  onlyOnce: 'It can only be opened once.',
  messageIs: 'The message: {text}',
  // sound and reports
  muteSound: 'Mute sound',
  report: 'Report this',
  reporting: 'Reporting...',
  reported: 'Reported. Thank you.',
  // the end screens
  burnedTitle: 'This howler has already been delivered.',
  burnedSub: "Nobody can read it again. That's the point.",
  expiredTitle: 'This howler expired before anyone opened it.',
  expiredSub: "Nobody can read it. That's the point.",
  notFoundTitle: 'Nothing here. Maybe it never existed.',
  sendYourOwn: 'Send your own',
  screamBack: 'Scream back',
  // the footer
  fanNotice: 'Fan project. No affiliation with Warner Bros. or J.K. Rowling.',
  madeBy: 'Made by',
  // the cookie notice (LGPD); analytics only, and only on the write screen
  cookies: 'Cookies',
  cookieTitle: 'Cookies',
  cookieText: 'With your permission, this screen uses Google Analytics cookies to count visits. They are optional: nothing is measured until you accept, and your message and your link are never sent. You can change your mind under "Cookies" at the bottom of the page.',
  cookieMore: 'Details',
  cookieLess: 'Fewer details',
  cookieWhoLabel: 'Who is responsible',
  cookieWho: 'Raabe, who made Howler. Contact: LinkedIn, linked at the bottom of the page.',
  cookieWhatLabel: 'What is measured, and why',
  cookieWhat: 'Visits to the write screen and its buttons, counted anonymously, to know whether people use Howler. No advertising.',
  cookieThirdLabel: 'Who receives it',
  cookieThird: 'Google (Google Tag Manager and Google Analytics), which may process the data outside Brazil. Never on the screens that have your link or your message.',
  cookieKeptLabel: 'Cookies and how long they last',
  cookieKept: '_ga and _ga_<id>, up to 2 years. Refusing later deletes them.',
  cookieLocalLabel: 'Always kept on your device',
  cookieLocal: 'Your theme, language, sound and this choice, in your browser only. They are needed for the site to work and are never sent.',
  cookieBasisLabel: 'Legal basis',
  cookieBasis: 'Your consent (LGPD, art. 7, I), which you can withdraw at any time.',
  cookieShort: 'Optional Google Analytics cookies to count visits, only with your OK. Your message and your link are never sent.',
  cookieClose: 'Close without choosing',
  cookieRefuse: 'Refuse',
  cookieAccept: 'Accept',
  authorOnLinkedIn: '{name} on LinkedIn (opens in a new tab)',
  // the controls
  // the accessible name must start with the visible text (WCAG 2.5.3, label in name)
  switchLanguage: 'PT: ver em português',
  languageShort: 'PT',
  useLightTheme: 'Use the light theme',
  useDarkTheme: 'Use the dark theme',
  // errors
  errSlowDown: 'Slow down. Too many howlers for now. Try again in a bit.',
  errTomorrow: "You've sent a lot of howlers today. Try again tomorrow.",
  errMinutes: 'Slow down. Try again in about {n} minutes.',
  errSecond: 'Slow down. Try again in {n} second.',
  errSeconds: 'Slow down. Try again in {n} seconds.',
  errNetwork: "Can't reach the server. Check your connection and try again.",
  errInvalid: 'That could not be sent.',
  errServer: 'Something broke on our side. Try again in a moment.',
  errGeneric: 'Something went wrong. Try again.',
} as const

const pt: Record<keyof typeof en, string> = {
  pitch: 'Escreve. A gente grita. Queima depois de ouvir.',
  replyNote: 'Isso gera um link novo para você enviar de volta. A resposta não volta sozinha.',
  tagline: 'O link funciona uma vez. Expira em 7 dias.',
  to: 'Para',
  toPlaceholder: 'alguém (opcional)',
  toLabel: 'Nome de quem recebe, opcional',
  messagePlaceholder: 'Grite aqui.',
  replyPlaceholder: 'Grite de volta.',
  messageLabel: 'Seu recado, até 140 caracteres',
  writtenToBeScreamed: 'Escrito para ser gritado',
  seal: 'Selar',
  sealing: 'Selando...',
  sealingWait: 'Preparando o grito. Leva alguns segundos.',
  yourLink: 'Seu link de uso único',
  sealed: 'Selado. Funciona uma vez.',
  sealedExpires: 'Expira em 7 dias.',
  sealedHint: 'Se você mesmo abrir, ele queima.',
  whatsapp: 'WhatsApp',
  sharedOnWhatsapp: 'Enviar pelo WhatsApp (abre em outra aba)',
  share: 'Compartilhar',
  copyLink: 'Copiar link',
  copied: 'Copiado',
  writeAnother: 'Escrever outro',
  for: 'Para',
  shareText: 'Alguém te enviou uma coisa.',
  opening: 'Abrindo...',
  loadingScreen: 'Carregando...',
  couldNotCheck: 'Não deu para verificar este howler.',
  tryAgain: 'Tentar de novo',
  someoneSent: 'Alguém te enviou uma coisa',
  openLabel: 'Abrir o howler. Ele só pode ser aberto uma vez.',
  forName: 'Para {name}.',
  tapTheSeal: 'Toque no selo.',
  loudSound: 'Som alto.',
  // recados prontos por ocasião (oferecidos enquanto o recado está vazio)
  suggest_friend_label: 'Cobrar amigo',
  suggest_friend_text: 'VOCÊ AINDA ME DEVE AQUELE DINHEIRO! EU FUI MUITO PACIENTE E A PACIÊNCIA ACABOU!',
  suggest_birthday_label: 'Aniversário',
  suggest_birthday_text: 'FELIZ ANIVERSÁRIO! MAIS UM ANO DE VIDA E NENHUM DE JUÍZO! EU TE AMO MESMO ASSIM!',
  suggest_scold_label: 'Bronca carinhosa',
  suggest_scold_text: 'EU ME PREOCUPO COM VOCÊ, SABIA? COME ALGUMA COISA, BEBE ÁGUA E VAI DORMIR, AGORA!',
  suggest_wakeup_label: 'Acorda pra vida',
  suggest_wakeup_text: 'ACORDA PRA VIDA! OS SEUS SONHOS NÃO VÃO SE REALIZAR SOZINHOS! LEVANTA!',
  suggest_congrats_label: 'Parabéns exagerado',
  suggest_congrats_text: 'PARABÉNS!!! ESTOU COM TANTO ORGULHO DE VOCÊ QUE VOU GRITAR, E OLHA SÓ, ESTOU GRITANDO!',
  suggest_dinner_label: 'Hora do jantar',
  suggest_dinner_text: 'O JANTAR ESTÁ PRONTO! FAZ UMA HORA QUE ESTÁ PRONTO! VEM ANTES QUE ESFRIE!',
  suggestionsLabel: 'Sem ideia do que dizer? Comece por um',
  hearExample: 'Ouvir um exemplo',
  closeExample: 'Fechar o exemplo',
  exampleDone: 'O exemplo terminou.',
  exampleMessage: 'QUEM COMEU O ÚLTIMO PEDAÇO DO BOLO?! EU VI AS MIGALHAS! VEM AQUI, AGORA!',
  turnDown: 'Abaixe o volume antes, ou silencie.',
  onlyOnce: 'Só pode ser aberto uma vez.',
  messageIs: 'O recado: {text}',
  muteSound: 'Silenciar som',
  report: 'Denunciar',
  reporting: 'Denunciando...',
  reported: 'Denunciado. Obrigada.',
  burnedTitle: 'Este howler já foi entregue.',
  burnedSub: 'Ninguém pode ler de novo. É esse o ponto.',
  expiredTitle: 'Este howler expirou antes de alguém abrir.',
  expiredSub: 'Ninguém pode ler. É esse o ponto.',
  notFoundTitle: 'Nada aqui. Talvez nunca tenha existido.',
  sendYourOwn: 'Envie o seu',
  screamBack: 'Responder gritando',
  fanNotice: 'Projeto de fã. Sem ligação com a Warner Bros. nem com J.K. Rowling.',
  madeBy: 'Feito por',
  cookies: 'Cookies',
  cookieTitle: 'Cookies',
  cookieText: 'Com a sua permissão, esta tela usa cookies do Google Analytics para contar visitas. Eles são opcionais: nada é medido antes do seu aceite, e o seu recado e o seu link nunca são enviados. Você pode mudar de ideia em "Cookies", no fim da página.',
  cookieMore: 'Detalhes',
  cookieLess: 'Menos detalhes',
  cookieWhoLabel: 'Quem é a responsável',
  cookieWho: 'Raabe, que fez o Howler. Contato: LinkedIn, no link no fim da página.',
  cookieWhatLabel: 'O que é medido, e para quê',
  cookieWhat: 'Visitas à tela de escrever e cliques nos botões dela, contados de forma anônima, para saber se as pessoas usam o Howler. Nada de anúncios.',
  cookieThirdLabel: 'Quem recebe',
  cookieThird: 'O Google (Google Tag Manager e Google Analytics), que pode tratar os dados fora do Brasil. Nunca nas telas que têm o seu link ou o seu recado.',
  cookieKeptLabel: 'Cookies e por quanto tempo',
  cookieKept: '_ga e _ga_<id>, por até 2 anos. Recusar depois apaga os dois.',
  cookieLocalLabel: 'Sempre guardado no seu aparelho',
  cookieLocal: 'O seu tema, idioma, som e esta escolha, só no seu navegador. São necessários para o site funcionar e nunca são enviados.',
  cookieBasisLabel: 'Base legal',
  cookieBasis: 'O seu consentimento (LGPD, art. 7º, I), que você pode retirar a qualquer momento.',
  cookieShort: 'Cookies opcionais do Google Analytics para contar visitas, só com o seu OK. O seu recado e o seu link nunca são enviados.',
  cookieClose: 'Fechar sem escolher',
  cookieRefuse: 'Recusar',
  cookieAccept: 'Aceitar',
  authorOnLinkedIn: '{name} no LinkedIn (abre em outra aba)',
  switchLanguage: 'EN: view in English',
  languageShort: 'EN',
  useLightTheme: 'Usar o tema claro',
  useDarkTheme: 'Usar o tema escuro',
  errSlowDown: 'Calma. Howlers demais por enquanto. Tente de novo daqui a pouco.',
  errTomorrow: 'Você enviou muitos howlers hoje. Tente de novo amanhã.',
  errMinutes: 'Calma. Tente de novo em cerca de {n} minutos.',
  errSecond: 'Calma. Tente de novo em {n} segundo.',
  errSeconds: 'Calma. Tente de novo em {n} segundos.',
  errNetwork: 'Não consegui falar com o servidor. Confira a conexão e tente de novo.',
  errInvalid: 'Não foi possível enviar isso.',
  errServer: 'Algo deu errado do nosso lado. Tente de novo em instantes.',
  errGeneric: 'Algo deu errado. Tente de novo.',
}

export const dictionaries: Record<Lang, Record<keyof typeof en, string>> = { en, pt }
export type Key = keyof typeof en

const STORAGE = 'howler.lang'

function initial(): Lang {
  try {
    const saved = localStorage.getItem(STORAGE)
    if (saved === 'en' || saved === 'pt') return saved
  } catch { /* private mode: no memory, the browser language decides */ }
  return typeof navigator !== 'undefined' && navigator.language?.toLowerCase().startsWith('pt') ? 'pt' : 'en'
}

/** The language on screen. Reading it inside a template or a computed makes that piece re-render when it changes. */
export const lang = ref<Lang>(initial())

function apply(): void {
  if (typeof document !== 'undefined') document.documentElement.lang = lang.value === 'pt' ? 'pt-BR' : 'en'
}
apply()

export function setLang(next: Lang): void {
  lang.value = next
  apply()
  try { localStorage.setItem(STORAGE, next) } catch { /* not remembered: fine */ }
}

/** Looks a key up in the current language and fills {placeholders}. */
export function t(key: Key, params?: Record<string, string | number>): string {
  const text = dictionaries[lang.value][key]
  return params ? text.replace(/\{(\w+)\}/g, (_, k: string) => String(params[k] ?? '')) : text
}
