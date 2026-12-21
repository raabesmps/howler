/*
 * The example's voice is a static file made once with the real voice pipeline (frontend/public/example/), so playing it
 * needs no API, no token and costs nothing per view. It is fetched and treated once per language and kept in memory;
 * warming it up when the button is touched or focused makes the click itself fast.
 */
import { prepareVoice } from '../audio/voice'
import type { Lang } from '../i18n'

const cache = new Map<Lang, Promise<AudioBuffer | null>>()

/** Part of the file name: the files are cached for a week under the same name, so a remade voice MUST get a new version (and scripts/make-example-voice.php the same one). */
export const EXAMPLE_VERSION = 'v1'
export const exampleUrl = (lang: Lang): string => `./example/example-${lang}-${EXAMPLE_VERSION}.wav`

/** Resolves to the treated voice, or null when it could not be loaded (the caller still shows the words). A failure is not remembered. */
export function loadExampleVoice(lang: Lang): Promise<AudioBuffer | null> {
  let pending = cache.get(lang)
  if (!pending) {
    pending = fetch(exampleUrl(lang))
      .then((res) => (res.ok ? res.arrayBuffer() : null))
      .then((bytes) => prepareVoice(bytes))
      .catch(() => null)
      .then((buffer) => { if (!buffer) cache.delete(lang); return buffer })
    cache.set(lang, pending)
  }
  return pending
}
