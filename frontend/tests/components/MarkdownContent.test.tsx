import { render, screen } from "@testing-library/react";
import MarkdownContent from "@/components/MarkdownContent";

const show = (content: string) =>
  render(<MarkdownContent content={content} />).container;

test.each([
  ["# Big", 2],
  ["## Medium", 3],
  ["### Small", 4],
])("%s sits one level down, the page title being the only h1", (md, level) => {
  show(md);
  expect(screen.getByRole("heading", { level })).toBeInTheDocument();
});

test("paragraphs, emphasis and links", () => {
  const html = show("A **bold**, *slanted* [link](https://a.test/x).\n\nSecond.");

  expect(html.querySelectorAll("p")).toHaveLength(2);
  expect(html.querySelector("strong")).toHaveTextContent("bold");
  expect(html.querySelector("em")).toHaveTextContent("slanted");
  expect(screen.getByRole("link", { name: "link" })).toHaveAttribute(
    "href",
    "https://a.test/x",
  );
});

test("lists, quotes and rules", () => {
  const html = show("- a\n- b\n\n1. c\n\n> said\n\n---");

  expect(html.querySelectorAll("ul li")).toHaveLength(2);
  expect(html.querySelectorAll("ol li")).toHaveLength(1);
  expect(html.querySelector("blockquote")).toHaveTextContent("said");
  expect(html.querySelector("hr")).toBeInTheDocument();
});

test("tables", () => {
  show("| Lens | Year |\n|---|---|\n| 50mm | 2019 |");

  expect(screen.getAllByRole("columnheader").map((c) => c.textContent)).toEqual([
    "Lens",
    "Year",
  ]);
  expect(screen.getAllByRole("cell").map((c) => c.textContent)).toEqual([
    "50mm",
    "2019",
  ]);
});

test("code in a sentence stays in it, a code block keeps its line breaks", () => {
  const html = show("Run `npm test`.\n\n```php\nfoo();\nbar();\n```");

  expect(html.querySelector("p code")).toHaveTextContent("npm test");
  expect(html.querySelector("pre code")?.textContent).toBe("foo();\nbar();\n");
  expect(html.querySelector("pre code")).toHaveClass("language-php");
});

test("HTML in a post is not run", () => {
  const html = show('Hi <img src=x onerror="alert(1)"> <script>alert(1)</script>');
  expect(html.querySelector("img, script")).toBeNull();
});

test("javascript: links are defused", () => {
  const html = show("[click](javascript:alert(1))");
  expect(html.querySelector("a")?.getAttribute("href")).toBe("");
});
