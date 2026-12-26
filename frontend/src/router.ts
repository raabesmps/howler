import { ref } from 'vue'
import { createRouter, createWebHashHistory, type Router } from 'vue-router'

/** Hash routing: the prototype is a static site, so a link such as /#/h/<token> works on any static host. */
export const router = createRouter({
  history: createWebHashHistory(),
  routes: [
    { path: '/', name: 'compose', component: () => import('./views/ComposeView.vue') },
    { path: '/sent/:token', name: 'sent', component: () => import('./views/ShareView.vue'), props: true },
    { path: '/h/:token', name: 'open', component: () => import('./views/OpenView.vue'), props: true },
    { path: '/:rest(.*)*', name: 'notfound', component: () => import('./views/NotFoundView.vue') },
  ],
  scrollBehavior: () => ({ top: 0 }),
})

/**
 * True when a screen change is taking noticeable time (more than 150 ms): the old screen is still showing and nothing says
 * the tap was heard. App.vue shows a thin bar then. Quick changes never flash it.
 */
export const navigating = ref(false)
export function trackNavigation(target: Router, delayMs = 150): void {
  let pending: ReturnType<typeof setTimeout> | undefined
  target.beforeEach(() => {
    clearTimeout(pending)
    pending = setTimeout(() => { navigating.value = true }, delayMs)
  })
  const done = (): void => { clearTimeout(pending); navigating.value = false }
  target.afterEach(done)
  target.onError(done)
}
trackNavigation(router)

/** Once the first screen is up and the browser is idle, fetch the other screens, so a tap on "Scream back" or "Seal it" changes screens at once. */
export function prefetchScreens(): void {
  const go = (): void => { for (const r of router.getRoutes()) if (typeof r.components?.default === 'function') void (r.components.default as () => Promise<unknown>)().catch(() => undefined) }
  if ('requestIdleCallback' in window) window.requestIdleCallback(go, { timeout: 4000 })
  else setTimeout(go, 1500)
}
