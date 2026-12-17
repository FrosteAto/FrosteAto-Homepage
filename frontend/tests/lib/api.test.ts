/** @jest-environment node */
import {
  apiImageUrl,
  formatAlbumDate,
  getAlbumBySlug,
  getAlbums,
  getMusicAlbums,
  getPhotos,
  getPostBySlug,
  getPosts,
  getRecipeBySlug,
  getRecipeCategories,
  getRecipes,
  getTags,
  imageOptimizerUrl,
  photoSettingsLine,
  photoSortDate,
  photoThumbnail,
  primaryCameraName,
} from "@/lib/api";
import { album, camera, photo, post, recipe, tag } from "../fixtures";
import { mockApi, mockApiError } from "../mockApi";

describe("collections", () => {
  test.each([
    ["getAlbums", getAlbums, "/api/albums"],
    ["getMusicAlbums", getMusicAlbums, "/api/music_albums"],
    ["getPhotos", () => getPhotos(), "/api/photos"],
    ["getTags", getTags, "/api/tags"],
    ["getPosts", getPosts, "/api/posts"],
    ["getRecipes", getRecipes, "/api/recipes"],
    ["getRecipeCategories", getRecipeCategories, "/api/recipe_categories"],
  ])("%s returns the members of %s", async (_name, get, path) => {
    mockApi({ [path]: [{ id: 1 }, { id: 2 }] });

    expect(await get()).toEqual([{ id: 1 }, { id: 2 }]);
  });

  test("asks for JSON-LD, cached for a minute", async () => {
    const fetchMock = mockApi({ "/api/tags": [] });

    await getTags();

    expect(fetchMock).toHaveBeenCalledWith("http://localhost:8000/api/tags", {
      headers: { Accept: "application/ld+json" },
      next: { revalidate: 60 },
    });
  });

  test.each([404, 429, 500])("a %i answer throws", async (status) => {
    mockApiError(status);

    await expect(getPosts()).rejects.toThrow(
      `API request to /api/posts failed: ${status}`,
    );
  });
});

describe("lookups by slug", () => {
  test.each([
    ["getAlbumBySlug", getAlbumBySlug, "/api/albums", album()],
    ["getPostBySlug", getPostBySlug, "/api/posts", post()],
    ["getRecipeBySlug", getRecipeBySlug, "/api/recipes", recipe()],
  ])("%s", async (_name, get, path, item) => {
    mockApi({
      [`${path}?slug=${item.slug}`]: [item],
      [`${path}?slug=missing`]: [],
    });

    expect(await get(item.slug)).toMatchObject({ id: item.id });
    expect(await get("missing")).toBeNull();
  });

  test.each([
    ["getAlbumBySlug", getAlbumBySlug],
    ["getPostBySlug", getPostBySlug],
    ["getRecipeBySlug", getRecipeBySlug],
  ])("%s can't have extra query parameters smuggled in", async (_name, get) => {
    const fetchMock = mockApiError(500);

    await expect(get("a&page=2#x")).rejects.toThrow();

    expect(String(fetchMock.mock.calls[0][0])).toMatch(
      /\?slug=a%26page%3D2%23x$/,
    );
  });
});

describe("getPhotos", () => {
  test("filters by album", async () => {
    mockApi({ "/api/photos?album.slug=lakes": [photo({ id: 1 })] });
    expect(await getPhotos({ albumSlug: "lakes" })).toHaveLength(1);
  });

  test("filters by tag", async () => {
    mockApi({ "/api/photos?tags.slug=snow": [photo({ id: 1 })] });
    expect(await getPhotos({ tagSlug: "snow" })).toHaveLength(1);
  });

  test("sorts newest first by date taken, else by upload date", async () => {
    mockApi({
      "/api/photos": [
        photo({ id: 1, takenAt: "2020-01-01T12:00:00+00:00" }),
        photo({ id: 2, takenAt: null, createdAt: "2022-01-01T12:00:00+00:00" }),
        photo({ id: 3, takenAt: "2024-01-01T12:00:00+00:00" }),
      ],
    });

    expect((await getPhotos()).map((p) => p.id)).toEqual([3, 2, 1]);
  });
});

test("an unreadable date sorts last instead of breaking the sort", () => {
  expect(photoSortDate(photo({ takenAt: "not a date" }))).toBe(0);
});

describe("formatAlbumDate", () => {
  test("is written out, day first", () => {
    expect(formatAlbumDate("2024-05-17T14:03:22+00:00")).toBe("17 May 2024");
  });

  test("is null for an unreadable date", () => {
    expect(formatAlbumDate("not a date")).toBeNull();
  });
});

describe("photoThumbnail", () => {
  test("uses the thumbnail made at upload time as it is", () => {
    const p = photo({ thumbnailUrl: "/media/photos/thumbs/a.jpg" });
    expect(photoThumbnail(p)).toEqual({
      src: "http://localhost:8000/media/photos/thumbs/a.jpg",
      preGenerated: true,
    });
  });

  test("falls back to resizing the original", () => {
    const p = photo({ thumbnailUrl: null, imageUrl: "/media/photos/a.jpg" });
    expect(photoThumbnail(p)).toEqual({
      src: "http://localhost:8000/media/photos/a.jpg",
      preGenerated: false,
    });
  });

  test("has no src when the photo has no image", () => {
    expect(photoThumbnail(photo({ imageUrl: null })).src).toBeNull();
  });
});

describe("photoSettingsLine", () => {
  test("lists camera and settings", () => {
    const p = photo({
      camera: camera({ name: "Canon EOS R6" }),
      aperture: "f/2.8",
      shutterSpeed: "1/500s",
      iso: 400,
      focalLength: "50mm",
    });
    expect(photoSettingsLine(p)).toBe(
      "Canon EOS R6 · f/2.8 · 1/500s · ISO 400 · 50mm",
    );
  });

  test("leaves out what is missing", () => {
    const p = photo({ aperture: "f/2.8", focalLength: "50mm" });
    expect(photoSettingsLine(p)).toBe("f/2.8 · 50mm");
  });

  test("is null when nothing is known", () => {
    expect(photoSettingsLine(photo())).toBeNull();
  });
});

describe("primaryCameraName", () => {
  const canon = camera({ name: "Canon" });
  const nikon = camera({ name: "Nikon" });

  test("is the camera used most", () => {
    const photos = [canon, nikon, nikon].map((c) => photo({ camera: c }));
    expect(primaryCameraName(photos)).toBe("Nikon");
  });

  test("a tie goes to the first one seen", () => {
    const photos = [nikon, canon].map((c) => photo({ camera: c }));
    expect(primaryCameraName(photos)).toBe("Nikon");
  });

  test("ignores photos without a camera", () => {
    const photos = [photo(), photo(), photo({ camera: canon })];
    expect(primaryCameraName(photos)).toBe("Canon");
  });

  test("is null when no photo has one", () => {
    expect(primaryCameraName([photo({ tags: [tag()] })])).toBeNull();
  });
});

describe("which address is used for what", () => {
  const ENV = process.env;
  afterEach(() => {
    process.env = ENV;
  });

  async function apiWith(env: Record<string, string>) {
    process.env = { ...ENV, ...env };
    let api!: typeof import("@/lib/api");
    await jest.isolateModulesAsync(async () => {
      api = await import("@/lib/api");
    });
    return api;
  }

  const production = {
    API_URL: "https://public.test",
    NEXT_PUBLIC_API_URL: "https://public.test",
    INTERNAL_API_URL: "http://backend:8000",
    NEXT_PUBLIC_INTERNAL_API_URL: "http://backend:8000",
  };

  test("browsers get the public address, never the Docker one", async () => {
    const api = await apiWith(production);
    expect(api.apiImageUrl("/a.jpg")).toBe("https://public.test/a.jpg");
    expect(api.SITE_URL).toBe("https://public.test");
  });

  test("the image optimizer gets the Docker one", async () => {
    const api = await apiWith(production);
    expect(api.imageOptimizerUrl("/a.jpg")).toBe("http://backend:8000/a.jpg");
  });

  test("server-side API calls go to the Docker one", async () => {
    const api = await apiWith(production);
    const fetchMock = mockApi({ "/api/tags": [] });
    await api.getTags();
    expect(fetchMock.mock.calls[0][0]).toBe("http://backend:8000/api/tags");
  });

  test("without internal addresses everything uses the public one", async () => {
    const api = await apiWith({
      API_URL: "https://public.test",
      NEXT_PUBLIC_API_URL: "https://public.test",
    });
    const fetchMock = mockApi({ "/api/tags": [] });
    await api.getTags();
    expect(fetchMock.mock.calls[0][0]).toBe("https://public.test/api/tags");
    expect(api.imageOptimizerUrl("/a.jpg")).toBe("https://public.test/a.jpg");
  });

  test("no path, no URL", () => {
    expect(apiImageUrl(null)).toBeNull();
    expect(imageOptimizerUrl(null)).toBeNull();
  });
});
