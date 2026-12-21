export class RequestError extends Error {
    constructor(
        message: string,
        readonly status: number,
    ) {
        super(message);
    }
}

const UNREACHABLE = 'Não foi possível falar com o servidor.';

const EXPLAINED: Record<number, string> = {
    419: 'A sessão expirou. Recarregue a página.',
    429: 'Muitas tentativas seguidas. Espere um pouco.',
};

/** What to tell the player about a request that failed. */
export const errorMessage = (failure: unknown) =>
    failure instanceof RequestError ? failure.message : UNREACHABLE;

const xsrfToken = () =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '',
    );

/** JSON requests to our own server; a body makes it a POST. */
export async function request<T>(url: string, body?: object): Promise<T> {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json',
            ...(body && {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            }),
        },
        body: body && JSON.stringify(body),
    });

    if (!response.ok) {
        const data = await response.json().catch(() => null);
        const errors = data?.errors as Record<string, string[]> | undefined;

        throw new RequestError(
            (errors && Object.values(errors)[0]?.[0]) ||
                EXPLAINED[response.status] ||
                UNREACHABLE,
            response.status,
        );
    }

    return (await response.json()) as T;
}
