/** @jest-environment node */
import { stripMarkdown } from "@/lib/markdown";

// Used for blog excerpts and the RSS feed, where raw markdown would show.
test.each([
  ["heading", "## Title", "Title"],
  ["bold", "some **bold** text", "some bold text"],
  ["italic", "some *italic* and _this_", "some italic and this"],
  ["strikethrough", "~~gone~~", "gone"],
  ["link", "see [my site](https://a.test/x)", "see my site"],
  ["reference link", "see [my site][1]", "see my site"],
  ["link definition", "[1]: https://a.test", ""],
  ["image", "![a cat](/cat.png)", "a cat"],
  ["footnote marker", "a claim[^1].", "a claim."],
  ["footnote text", "[^1]: the source", ""],
  ["inline code", "run `npm test` now", "run npm test now"],
  ["quote", "> quoted", "quoted"],
  ["bullet", "- item", "item"],
  ["nested bullet", "  * item", "item"],
  ["numbered item", "12. item", "item"],
  ["task, open", "- [ ] todo", "todo"],
  ["task, done", "- [x] done", "done"],
  ["thematic break", "---", ""],
  ["plain text", "2 - 1 = 1, #1 fan", "2 - 1 = 1, #1 fan"],
])("%s", (_name, markdown, text) => {
  expect(stripMarkdown(markdown)).toBe(text);
});

test("code blocks keep their code but lose the fences", () => {
  expect(stripMarkdown("```php\necho 1;\n```").trim()).toBe("echo 1;");
});

test("tables are dropped, the text around them stays", () => {
  const text = stripMarkdown("Before\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\nAfter");
  expect(text.replace(/\s+/g, " ")).toBe("Before After");
});
