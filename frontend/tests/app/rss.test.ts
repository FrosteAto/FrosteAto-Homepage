/** @jest-environment node */
import { GET } from "@/app/blog/rss.xml/route";
import type { Post } from "@/lib/api";
import { post } from "../fixtures";
import { mockApi, mockApiError } from "../mockApi";

async function feed(posts: Post[]) {
  mockApi({ "/api/posts": posts });
  return (await GET()).text();
}

test("is served as RSS", async () => {
  mockApi({ "/api/posts": [] });
  const response = await GET();
  expect(response.status).toBe(200);
  expect(response.headers.get("Content-Type")).toBe(
    "application/rss+xml; charset=utf-8",
  );
});

test("has one item per post", async () => {
  const xml = await feed([
    post({ title: "Second", slug: "second", body: "Some **bold**\n\nwords." }),
    post({ title: "First", slug: "first" }),
  ]);

  expect(xml.match(/<item>/g)).toHaveLength(2);
  expect(xml).toContain("<title>Second</title>");
  expect(xml).toContain("<link>http://localhost:8000/blog/second</link>");
  expect(xml).toContain("<guid>http://localhost:8000/blog/second</guid>");
  expect(xml).toContain("<pubDate>Fri, 17 May 2024 14:03:22 GMT</pubDate>");
  expect(xml).toContain("<description>Some bold words.</description>");
  expect(xml.indexOf("Second")).toBeLessThan(xml.indexOf("First"));
});

test("without posts it is still a valid, empty feed", async () => {
  const xml = await feed([]);
  expect(xml).toMatch(/^<\?xml version="1\.0" encoding="UTF-8"\?>\n<rss/);
  expect(xml).toMatch(/<\/channel>\n<\/rss>$/);
  expect(xml).not.toContain("<item>");
});

test("special characters can't break the XML", async () => {
  const xml = await feed([
    post({ title: `Fish & "Chips" <3`, body: "It's 1 < 2 && 3 > 2" }),
  ]);
  expect(xml).toContain("<title>Fish &amp; &quot;Chips&quot; &lt;3</title>");
  expect(xml).toContain(
    "<description>It&apos;s 1 &lt; 2 &amp;&amp; 3 &gt; 2</description>",
  );
});

test("the 300-character cut never lands inside an escaped character", async () => {
  const xml = await feed([post({ body: "a".repeat(299) + "&b" })]);
  expect(xml).toContain(`<description>${"a".repeat(299)}&amp;</description>`);
});

test("API down: an error, not an empty feed that readers would believe", async () => {
  mockApiError(500);
  await expect(GET()).rejects.toThrow("failed: 500");
});
