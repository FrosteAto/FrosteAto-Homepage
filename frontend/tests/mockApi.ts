type Routes = Record<string, object[]>;

/**
 * Answers fetch() like the Symfony API would, keyed by path + query, e.g.
 * { "/api/posts?slug=hello": [post()] }. Anything not listed is a network
 * error. Null fields are left out of the JSON, as API Platform does.
 */
export function mockApi(routes: Routes) {
  return jest.spyOn(globalThis, "fetch").mockImplementation(async (input) => {
    const { pathname, search } = new URL(String(input));
    const member = routes[pathname + search];
    if (!member) throw new Error(`No mock for ${pathname}${search}`);

    const json = JSON.stringify({ member, totalItems: member.length }, (_, v) =>
      v === null ? undefined : v,
    );
    return {
      ok: true,
      status: 200,
      json: async () => JSON.parse(json),
    } as Response;
  });
}

/** The API answers, but with an error status. */
export function mockApiError(status: number) {
  return jest
    .spyOn(globalThis, "fetch")
    .mockResolvedValue({ ok: false, status } as Response);
}
