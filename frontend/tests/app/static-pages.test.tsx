import { existsSync } from "node:fs";
import path from "node:path";
import { render, screen } from "@testing-library/react";
import Home from "@/app/page";
import KhionePage from "@/app/khione/page";
import SoftwarePage from "@/app/software/page";
import { imageSource } from "../fixtures";

const root = path.join(__dirname, "../..");
const hrefs = (html: HTMLElement) =>
  [...html.querySelectorAll("a")].map((a) => a.getAttribute("href")!);

// These pages are written by hand, so what breaks them is a typo in a path.
describe.each([
  ["/", Home, "FrosteAto"],
  ["/software", SoftwarePage, "Software Development"],
  ["/khione", KhionePage, "An Arch-based Linux distribution"],
])("%s", (_route, Page, text) => {
  test("renders", () => {
    const { container } = render(<Page />);
    expect(container).toHaveTextContent(text);
  });

  test("every image exists in public/", () => {
    const { container } = render(<Page />);
    const images = [...container.querySelectorAll("img")].map(
      (img) => imageSource(img).url,
    );

    expect(images.length).toBeGreaterThan(0);
    expect(
      images.filter((src) => !existsSync(path.join(root, "public", src))),
    ).toEqual([]);
  });

  test("every internal link leads to a page that exists", () => {
    const { container } = render(<Page />);
    const internal = hrefs(container).filter((href) => href.startsWith("/"));

    expect(
      internal.filter(
        (href) => !existsSync(path.join(root, "src/app", href, "page.tsx")),
      ),
    ).toEqual([]);
  });

  test("every #link leads to a section on the page, and ids are unique", () => {
    const { container } = render(<Page />);
    const ids = [...container.querySelectorAll("[id]")].map((el) => el.id);
    const targets = hrefs(container).filter((href) => href.startsWith("#"));

    expect(targets.filter((href) => !ids.includes(href.slice(1)))).toEqual([]);
    expect(new Set(ids).size).toBe(ids.length);
  });
});

test("the home page links to every section, as a file tree", () => {
  render(<Home />);
  const tree = screen
    .getAllByRole("link")
    .filter((a) => a.getAttribute("href")!.startsWith("/"));

  expect(tree.map((a) => a.getAttribute("href"))).toEqual([
    "/software",
    "/khione",
    "/photography",
    "/music",
    "/recipes",
    "/blog",
  ]);
  expect(tree.map((a) => a.textContent!.slice(0, 3))).toEqual([
    "├──",
    "├──",
    "├──",
    "├──",
    "├──",
    "└──",
  ]);
});

test("Khione has a jump link and a section for all four editions", () => {
  const { container } = render(<KhionePage />);

  expect(hrefs(container).filter((href) => href.startsWith("#"))).toEqual([
    "#desktop",
    "#server",
    "#node",
    "#ulw",
  ]);
  expect([...container.querySelectorAll("section")].map((s) => s.id)).toEqual([
    "desktop",
    "server",
    "node",
    "ulw",
  ]);
});
