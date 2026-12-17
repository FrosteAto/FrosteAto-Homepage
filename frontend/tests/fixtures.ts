import type {
  Album,
  Camera,
  MusicAlbum,
  Photo,
  Post,
  Recipe,
  RecipeCategory,
  Tag,
} from "@/lib/api";

// Shapes match what the Symfony API returns (see backend PhotographyApiTest /
// ContentApiTest). Each factory takes overrides so a test only spells out the
// fields it is actually about.

let nextId = 1000;
const id = () => nextId++;

export function camera(overrides: Partial<Camera> = {}): Camera {
  const name = overrides.name ?? "Canon EOS R6";
  return {
    id: id(),
    name,
    slug: name.toLowerCase().replace(/[^a-z0-9]+/g, "-"),
    ...overrides,
  };
}

export function tag(overrides: Partial<Tag> = {}): Tag {
  const name = overrides.name ?? "landscape";
  return { id: id(), name, slug: name.toLowerCase(), ...overrides };
}

export function photo(overrides: Partial<Photo> = {}): Photo {
  return {
    id: id(),
    title: "Sunset",
    album: null,
    tags: [],
    camera: null,
    takenAt: null,
    imageUrl: "/media/photos/a1b2c3.jpg",
    thumbnailUrl: null,
    createdAt: "2024-01-01T00:00:00+00:00",
    featured: false,
    aperture: null,
    shutterSpeed: null,
    iso: null,
    focalLength: null,
    ...overrides,
  };
}

export function album(overrides: Partial<Album> = {}): Album {
  const name = overrides.name ?? "Lake District";
  return {
    id: id(),
    name,
    slug: name.toLowerCase().replace(/[^a-z0-9]+/g, "-"),
    description: null,
    coverPhoto: null,
    takenAt: null,
    lens: null,
    createdAt: "2024-01-01T00:00:00+00:00",
    ...overrides,
  };
}

export function post(overrides: Partial<Post> = {}): Post {
  const title = overrides.title ?? "Hello world";
  return {
    id: id(),
    title,
    slug: title.toLowerCase().replace(/[^a-z0-9]+/g, "-"),
    body: "Some **markdown** body.",
    publishedAt: "2024-05-17T14:03:22+00:00",
    ...overrides,
  };
}

export function recipeCategory(
  overrides: Partial<RecipeCategory> = {},
): RecipeCategory {
  const name = overrides.name ?? "Dinner";
  return { id: id(), name, slug: name.toLowerCase(), ...overrides };
}

export function recipe(overrides: Partial<Recipe> = {}): Recipe {
  const title = overrides.title ?? "Ramen";
  return {
    id: id(),
    title,
    slug: title.toLowerCase().replace(/[^a-z0-9]+/g, "-"),
    description: null,
    category: null,
    ingredients: "Noodles\nBroth",
    steps: "Boil\nServe",
    authorNotes: null,
    servings: null,
    prepTime: null,
    cookTime: null,
    kcalPerServing: 550,
    proteinPerServing: null,
    imageUrl: null,
    publishedAt: "2024-05-17T14:03:22+00:00",
    createdAt: "2024-05-17T14:03:22+00:00",
    ...overrides,
  };
}

export function musicAlbum(overrides: Partial<MusicAlbum> = {}): MusicAlbum {
  return {
    id: id(),
    title: "First Light",
    description: null,
    coverImageUrl: null,
    bandcampUrl: null,
    createdAt: "2024-01-01T00:00:00+00:00",
    ...overrides,
  };
}

// The URL an <img> rendered by next/image will actually load: the raw src
// when `unoptimized`, otherwise the original URL wrapped in /_next/image.
export function imageSource(img: HTMLElement): {
  url: string;
  optimized: boolean;
} {
  const src = img.getAttribute("src") ?? "";
  if (src.startsWith("/_next/image?")) {
    const url = new URLSearchParams(src.split("?")[1]).get("url") ?? "";
    return { url, optimized: true };
  }
  return { url: src, optimized: false };
}
