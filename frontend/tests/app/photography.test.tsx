import { render, screen } from "@testing-library/react";
import PhotographyPage from "@/app/photography/page";
import AlbumPage, {
  generateMetadata as albumMetadata,
} from "@/app/photography/[slug]/page";
import PhotoTagPage, {
  generateMetadata as tagMetadata,
} from "@/app/photography/tag/[slug]/page";
import type { Album, Photo } from "@/lib/api";
import { album, camera, photo } from "../fixtures";
import { mockApi, mockApiError } from "../mockApi";

const params = (slug: string) => ({ params: Promise.resolve({ slug }) });

describe("/photography", () => {
  test("lists albums newest first", async () => {
    mockApi({
      "/api/albums": [
        album({ name: "Old", takenAt: "2020-01-01T12:00:00+00:00" }),
        album({ name: "New", takenAt: "2024-01-01T12:00:00+00:00" }),
      ],
      "/api/photos": [],
    });
    render(await PhotographyPage());

    const [first, second] = screen.getAllByRole("link");
    expect(first).toHaveTextContent("New");
    expect(second).toHaveTextContent("Old");
  });

  test("says so when there are no albums", async () => {
    mockApi({ "/api/albums": [], "/api/photos": [] });
    render(await PhotographyPage());
    expect(screen.getByText(/No albums yet/)).toBeInTheDocument();
    expect(screen.queryByRole("checkbox")).toBeNull();
  });

  test("says so when the API is down, instead of crashing", async () => {
    mockApiError(503);
    render(await PhotographyPage());
    expect(screen.getByText(/Couldn't reach the photo/)).toBeInTheDocument();
    expect(screen.queryByText(/No albums yet/)).toBeNull();
  });
});

describe("/photography/[slug]", () => {
  async function show(a: Album, photos: Photo[]) {
    mockApi({
      [`/api/albums?slug=${a.slug}`]: [a],
      [`/api/photos?album.slug=${a.slug}`]: photos,
    });
    render(await AlbumPage(params(a.slug)));
  }
  const canon = camera({ name: "Canon" });
  const lens = { id: 1, name: "RF 50mm", slug: "rf-50mm" };

  test("shows the album and its photos", async () => {
    await show(
      album({ name: "Lakes", description: "Wet.", takenAt: "2024-05-17T12:00:00+00:00" }),
      [photo({ title: "One" }), photo({ title: "Two" })],
    );

    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent("Lakes");
    expect(screen.getByText("Wet.")).toBeInTheDocument();
    expect(screen.getByText("17 May 2024 · 2 photos")).toBeInTheDocument();
    expect(screen.getAllByRole("button")).toHaveLength(2);
    expect(screen.getByRole("link", { name: /All albums/ })).toHaveAttribute(
      "href",
      "/photography",
    );
  });

  test.each([
    ["camera and lens", canon, lens, "1 photo · Shot on a Canon with a RF 50mm lens"],
    ["camera only", canon, null, "1 photo · Shot on a Canon"],
    ["lens only", null, lens, "1 photo · Shot with a RF 50mm lens"],
    ["neither", null, null, "1 photo"],
  ])("gear line: %s", async (_name, c, l, line) => {
    await show(album({ lens: l }), [photo({ camera: c })]);
    expect(screen.getByText(line)).toBeInTheDocument();
  });

  test("featured photos come first, and stay in the full list", async () => {
    await show(album(), [
      photo({ title: "Best", featured: true }),
      photo({ title: "Other" }),
    ]);

    expect(
      screen.getAllByRole("heading", { level: 2 }).map((h) => h.textContent),
    ).toEqual(["Featured", "All Photos"]);
    expect(
      screen.getAllByRole("img").map((i) => i.getAttribute("alt")),
    ).toEqual(["Best", "Best", "Other"]);
  });

  test("no Featured section when nothing is featured", async () => {
    await show(album(), [photo()]);
    expect(screen.queryByRole("heading", { level: 2 })).toBeNull();
  });

  test("an empty album says so", async () => {
    await show(album(), []);
    expect(screen.getByText("No photos in this album yet.")).toBeInTheDocument();
  });

  test("an unknown slug is a 404", async () => {
    mockApi({ "/api/albums?slug=nope": [] });
    await expect(AlbumPage(params("nope"))).rejects.toThrow("404");
  });

  test("the tab title", async () => {
    mockApi({
      "/api/albums?slug=lakes": [album({ name: "Lakes" })],
      "/api/albums?slug=nope": [],
    });
    expect(await albumMetadata(params("lakes"))).toEqual({
      title: "Lakes | Photography",
    });
    expect(await albumMetadata(params("nope"))).toEqual({
      title: "Album not found",
    });
  });
});

describe("/photography/tag/[slug]", () => {
  test("shows the photos with that tag", async () => {
    mockApi({ "/api/photos?tags.slug=snow": [photo(), photo()] });
    render(await PhotoTagPage(params("snow")));

    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent("#snow");
    expect(screen.getAllByRole("button")).toHaveLength(2);
  });

  test("a tag without photos is a 404", async () => {
    mockApi({ "/api/photos?tags.slug=nope": [] });
    await expect(PhotoTagPage(params("nope"))).rejects.toThrow("404");
  });

  test("the tab title", async () => {
    expect(await tagMetadata(params("snow"))).toEqual({
      title: "#snow | Photography",
    });
  });
});
