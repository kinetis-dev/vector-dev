export default defineNuxtRouteMiddleware((to) => {
    const runtime = useVectorRuntime()
    const auth = useVectorAuthStore()

    // hosted: the user and the signed-in state come from the shell page's `window.__VECTOR__`
    auth.restore()

    if (runtime.hosted) {
        return // the application gated the shell page before it was served
    }

    const appConfig = useAppConfig()

    if (!auth.isAuthenticated) {
        return navigateTo({ path: `${appConfig.vector.basePath || ''}/login`, query: { redirect: to.fullPath } })
    }
})
