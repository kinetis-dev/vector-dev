import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { endpoint, standaloneApi } from '../endpoints'

const cleanups: (() => void)[] = []
const mock = (...args: Parameters<typeof endpoint>) => {
    const registered = endpoint(...args)
    cleanups.push(registered.unregister)
    return registered
}

beforeEach(() => {
    standaloneApi()
    useVectorAuthStore().clear()
})

afterEach(() => {
    cleanups.splice(0).forEach(unregister => unregister())
    delete window.__VECTOR__
})

describe('useVectorApi, standalone (bearer)', () => {
    it('sends the in-memory token as a bearer header', async () => {
        const auth = useVectorAuthStore()
        auth.adopt('token-123', 3600, { id: 1, name: 'Vector Admin' })
        const probe = mock('/vector/probe', { body: { ok: true } })

        await useVectorApi()('/vector/probe')

        expect(probe.requests[0]!.headers.get('authorization')).toBe('Bearer token-123')
    })

    it('sends no authorization header without a token', async () => {
        const probe = mock('/vector/probe', { body: { ok: true } })

        await useVectorApi()('/vector/probe')

        expect(probe.requests[0]!.headers.get('authorization')).toBeNull()
    })

    it('never sends a CSRF token', async () => {
        useVectorAuthStore().adopt('token-123', 3600, { id: 1, name: 'Vector Admin' })
        const probe = mock('/vector/probe', { body: {} }, 'POST')

        await useVectorApi()('/vector/probe', { method: 'POST', body: {} })

        expect(probe.requests[0]!.headers.get('x-csrf-token')).toBeNull()
    })

    it('signs the user out and goes to the login page on a 401', async () => {
        const auth = useVectorAuthStore()
        auth.adopt('expired', 3600, { id: 1, name: 'Vector Admin' })
        mock('/vector/probe', { status: 401, body: { error: 'Unauthenticated.' } })

        await expect(useVectorApi()('/vector/probe')).rejects.toMatchObject({ status: 401 })

        expect(auth.token).toBeNull()
        expect(auth.user).toBeNull()
        expect(useRouter().currentRoute.value.path).toBe('/login')
    })

    it('on a 401 renews the session once and repeats the request', async () => {
        const auth = useVectorAuthStore()
        mock('/auth/login', { body: { accessToken: 'revoked', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-1', refreshExpiresIn: 3600, user: { id: 1, name: 'Vector Admin' } } }, 'POST')
        const refresh = mock('/auth/refresh', { body: { accessToken: 'renewed', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-2', refreshExpiresIn: 3600, user: { id: 1, name: 'Vector Admin' } } }, 'POST')
        const probe = mock('/vector/probe', request => request.headers.get('authorization') === 'Bearer renewed' ? { body: { ok: true } } : { status: 401, body: { error: 'Unauthenticated.' } }, 'POST')
        await auth.login('admin@vector.local', 'password')

        const answer = await useVectorApi()('/vector/probe', { method: 'POST', body: { a: 1 } })

        expect(answer).toEqual({ ok: true })
        expect(refresh.requests).toHaveLength(1)
        expect(probe.requests.map(r => r.headers.get('authorization'))).toEqual(['Bearer revoked', 'Bearer renewed'])
        expect(auth.token).toBe('renewed')
    })

    it('repeats a request refused for a token already renewed, without renewing again', async () => {
        const auth = useVectorAuthStore()
        mock('/auth/login', { body: { accessToken: 'revoked', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-1', refreshExpiresIn: 3600, user: { id: 1, name: 'Vector Admin' } } }, 'POST')
        const refresh = mock('/auth/refresh', { body: { accessToken: 'renewed', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-2', refreshExpiresIn: 3600, user: { id: 1, name: 'Vector Admin' } } }, 'POST')
        let release!: () => void
        const held = new Promise<void>((resolve) => { release = resolve })
        // the slow request's 401 arrives only after the fast one's renewal finished
        const slow = mock('/vector/slow', async (request) => {
            if (request.headers.get('authorization') === 'Bearer renewed') return { body: { ok: 'slow' } }
            await held
            return { status: 401, body: { error: 'Unauthenticated.' } }
        })
        mock('/vector/fast', request => request.headers.get('authorization') === 'Bearer renewed' ? { body: { ok: 'fast' } } : { status: 401, body: { error: 'Unauthenticated.' } })
        await auth.login('admin@vector.local', 'password')
        const api = useVectorApi()

        const slowAnswer = api('/vector/slow')
        await vi.waitFor(() => expect(slow.requests).toHaveLength(1))
        expect(await api('/vector/fast')).toEqual({ ok: 'fast' })
        release()

        expect(await slowAnswer).toEqual({ ok: 'slow' })
        expect(refresh.requests).toHaveLength(1)
        expect(auth.token).toBe('renewed')
        expect(auth.refreshToken).toBe('r-2')
    })

    it('signs out once when the renewal several refused requests wait on fails', async () => {
        const auth = useVectorAuthStore()
        mock('/auth/login', { body: { accessToken: 'revoked', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-1', refreshExpiresIn: 3600, user: { id: 1, name: 'Vector Admin' } } }, 'POST')
        const refresh = mock('/auth/refresh', { status: 401, body: { error: 'Invalid refresh token.' } }, 'POST')
        mock('/vector/probe', { status: 401, body: { error: 'Unauthenticated.' } })
        await auth.login('admin@vector.local', 'password')
        const push = vi.spyOn(useRouter(), 'push')
        const api = useVectorApi()

        const answers = await Promise.allSettled([api('/vector/probe'), api('/vector/probe'), api('/vector/probe')])

        expect(answers.map(answer => answer.status)).toEqual(['rejected', 'rejected', 'rejected'])
        expect(refresh.requests).toHaveLength(1)
        expect(push).toHaveBeenCalledTimes(1)
        expect(auth.token).toBeNull()
        expect(useRouter().currentRoute.value.path).toBe('/login')
    })

    describe('a 401 while impersonating (an impersonation token is never renewed)', () => {
        const admin = { id: 1, name: 'Vector Admin' }

        async function impersonate() {
            mock('/auth/login', { body: { accessToken: 'as-admin', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-1', refreshExpiresIn: 3600, user: admin } }, 'POST')
            const auth = useVectorAuthStore()
            await auth.login('admin@vector.local', 'password')
            auth.adopt('as-editor', 60, { id: 2, name: 'Demo Editor' })
            useState('vector.impersonator').value = { id: 1, name: null }
            useVectorNotifications().queue.value = []

            return auth
        }

        it('ends the impersonation in the signer\'s own session, once, without repeating the requests as them', async () => {
            const auth = await impersonate()
            const refresh = mock('/auth/refresh', { body: { accessToken: 'renewed', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-2', refreshExpiresIn: 3600, user: admin } }, 'POST')
            const probe = mock('/vector/probe', request => request.headers.get('authorization') === 'Bearer renewed' ? { body: { ok: true } } : { status: 401, body: { error: 'Unauthenticated.' } }, 'POST')
            mock('/vector/schema', { body: { version: DESCRIPTOR_VERSION, resources: [] } })
            const push = vi.spyOn(useRouter(), 'push')
            const api = useVectorApi()

            const answers = await Promise.allSettled([1, 2, 3].map(n => api('/vector/probe', { method: 'POST', body: { n } })))

            expect(answers.map(answer => answer.status)).toEqual(['rejected', 'rejected', 'rejected'])
            expect(probe.requests.map(r => r.headers.get('authorization'))).toEqual(['Bearer as-editor', 'Bearer as-editor', 'Bearer as-editor'])
            expect(refresh.requests.map(r => r.body)).toEqual([{ refreshToken: 'r-1' }])
            expect(auth.token).toBe('renewed')
            expect(auth.user).toEqual(admin)
            expect(useState('vector.impersonator').value).toBeNull()
            expect(push).toHaveBeenCalledTimes(1)
            expect(useRouter().currentRoute.value.path).toBe('/')
            expect(useVectorNotifications().queue.value.map(toast => toast.text)).toEqual([useVectorT().t('shell.impersonation.ended')])
        })

        it('sends the admin to sign in again, saying why, when their own session cannot be renewed', async () => {
            const auth = await impersonate()
            mock('/auth/refresh', { status: 401, body: { error: 'Invalid refresh token.' } }, 'POST')
            mock('/vector/probe', { status: 401, body: { error: 'Unauthenticated.' } })
            const push = vi.spyOn(useRouter(), 'push')
            const api = useVectorApi()

            await Promise.allSettled([api('/vector/probe'), api('/vector/probe')])

            expect(auth.token).toBeNull()
            expect(auth.refreshToken).toBeNull()
            expect(push).toHaveBeenCalledTimes(1)
            expect(useRouter().currentRoute.value.path).toBe('/login')
            expect(useRouter().currentRoute.value.query.reason).toBe('impersonation')
        })

        it('leaves the signer\'s new session alone on a late 401 for the impersonation token', async () => {
            const auth = await impersonate()
            mock('/auth/refresh', { body: { accessToken: 'renewed', tokenType: 'Bearer', expiresIn: 900, refreshToken: 'r-2', refreshExpiresIn: 3600, user: admin } }, 'POST')
            mock('/vector/schema', { body: { version: DESCRIPTOR_VERSION, resources: [] } })
            let release!: () => void
            const held = new Promise<void>((resolve) => { release = resolve })
            const slow = mock('/vector/slow', async () => {
                await held
                return { status: 401, body: { error: 'Unauthenticated.' } }
            })
            mock('/vector/fast', request => request.headers.get('authorization') === 'Bearer renewed' ? { body: { ok: true } } : { status: 401, body: { error: 'Unauthenticated.' } })
            const api = useVectorApi()

            const slowAnswer = api('/vector/slow')
            await vi.waitFor(() => expect(slow.requests).toHaveLength(1))
            await expect(api('/vector/fast')).rejects.toMatchObject({ status: 401 })
            await api('/vector/fast')
            const push = vi.spyOn(useRouter(), 'push')
            release()

            await expect(slowAnswer).rejects.toMatchObject({ status: 401 })
            expect(slow.requests).toHaveLength(1) // not repeated as the admin
            expect(auth.token).toBe('renewed')
            expect(push).not.toHaveBeenCalled()
        })
    })

    it('leaves the session alone on other errors', async () => {
        const auth = useVectorAuthStore()
        auth.adopt('token-123', 3600, { id: 1, name: 'Vector Admin' })
        mock('/vector/probe', { status: 403, body: { error: 'Forbidden.' } })

        await expect(useVectorApi()('/vector/probe')).rejects.toMatchObject({ status: 403 })

        expect(auth.token).toBe('token-123')
    })
})

describe('useVectorApi, hosted (cookie)', () => {
    function host(csrfToken: string | null) {
        window.__VECTOR__ = {
            apiBase: '',
            basePath: '',
            authMode: 'cookie',
            loginUrl: '/login',
            logoutUrl: '/logout',
            csrfToken,
            cspNonce: null,
            user: { id: 1, name: 'Vector Admin' },
            branding: null,
            extensions: [],
        }
    }

    it('sends the CSRF token on unsafe methods only', async () => {
        host('csrf-abc')
        const write = mock('/vector/probe', { body: {} }, 'PATCH')
        const read = mock('/vector/probe', { body: {} }, 'GET')

        await useVectorApi()('/vector/probe', { method: 'PATCH', body: {} })
        await useVectorApi()('/vector/probe')

        expect(write.requests[0]!.headers.get('x-csrf-token')).toBe('csrf-abc')
        expect(read.requests[0]!.headers.get('x-csrf-token')).toBeNull()
    })

    it('never sends a bearer token, even with one in the store', async () => {
        host('csrf-abc')
        useVectorAuthStore().adopt('token-123', 3600, { id: 1, name: 'Vector Admin' })
        const probe = mock('/vector/probe', { body: {} })

        await useVectorApi()('/vector/probe')

        expect(probe.requests[0]!.headers.get('authorization')).toBeNull()
    })
})

describe('vectorErrorMessage', () => {
    it('reads either Kinetis error shape', () => {
        expect(vectorErrorMessage({ data: { error: 'Forbidden.' } })).toBe('Forbidden.')
        expect(vectorErrorMessage({ data: { detail: 'Record not found.' } })).toBe('Record not found.')
    })

    it('reads a problem+json detail, then its title', () => {
        expect(vectorErrorMessage({ data: { title: 'Conflict', detail: 'The record changed.' }, message: '[PATCH] 409' })).toBe('The record changed.')
        expect(vectorErrorMessage({ data: { type: 'about:blank', title: 'Too Many Requests', status: 429 }, message: '[GET] 429' })).toBe('Too Many Requests')
    })

    it('says the server rejected the request for anything else, never the client\'s own error text', () => {
        const rejected = 'The server rejected the request.'

        expect(vectorErrorMessage({ data: { title: 42 }, message: '[GET] "https://api.example/vector/r/orders": 500 Internal Server Error' })).toBe(rejected)
        expect(vectorErrorMessage({ data: '<html>Bad Gateway</html>', message: '[GET] "/vector/r/orders": 502 Bad Gateway' })).toBe(rejected)
        expect(vectorErrorMessage({ message: '[POST] "/vector/r/orders": <no response> fetch failed' })).toBe(rejected)
        expect(vectorErrorMessage(new Error('Boom'))).toBe(rejected)
        expect(vectorErrorMessage('plain')).toBe(rejected)
    })
})
