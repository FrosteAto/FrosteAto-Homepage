import { render, screen, within } from "@testing-library/react";
import BlogPage from "@/app/blog/page";
import BlogPostPage, { generateMetadata } from "@/app/blog/[slug]/page";
import { post } from "../fixtures";
import { mockApi, mockApiError } from "../mockApi";

const params = (slug: string) => ({ params: Promise.resolve({ slug }) });

describe("/blog", () => {
  test("lists posts with title, date, excerpt and links", async () => {
    mockApi({
      "/api/posts": [
        post({ title: "Second", slug: "second", body: "# Hi\n\nSome **bold** words." }),
        post({ title: "First", slug: "first" }),
      ],
    });
    render(await BlogPage());

    const articles = screen.getAllByRole("article");
    expect(
      articles.map((a) => within(a).getByRole("heading").textContent),
    ).toEqual(["Second", "First"]);
    expect(articles[0]).toHaveTextContent("17 May 2024");
    expect(within(articles[0]).getByText("Hi Some bold words.")).toBeInTheDocument();
    within(articles[0])
      .getAllByRole("link")
      .forEach((a) => expect(a).toHaveAttribute("href", "/blog/second"));
  });

  test("long posts are cut to 200 characters, shorter ones aren't", async () => {
    mockApi({
      "/api/posts": [post({ body: "a".repeat(201) }), post({ body: "b".repeat(200) })],
    });
    render(await BlogPage());

    expect(screen.getByText("a".repeat(200) + "…")).toBeInTheDocument();
    expect(screen.getByText("b".repeat(200))).toBeInTheDocument();
  });

  test("links to the RSS feed", async () => {
    mockApi({ "/api/posts": [] });
    render(await BlogPage());
    expect(screen.getByRole("link", { name: "RSS" })).toHaveAttribute(
      "href",
      "/blog/rss.xml",
    );
  });

  test("says so when there are no posts", async () => {
    mockApi({ "/api/posts": [] });
    render(await BlogPage());
    expect(screen.getByText(/Nothing posted yet/)).toBeInTheDocument();
  });

  test("says so when the API is down, instead of crashing", async () => {
    mockApiError(500);
    render(await BlogPage());
    expect(screen.getByText(/Couldn't reach the blog/)).toBeInTheDocument();
    expect(screen.queryByText(/Nothing posted yet/)).toBeNull();
  });
});

describe("/blog/[slug]", () => {
  test("renders the post's markdown", async () => {
    mockApi({
      "/api/posts?slug=hello": [
        post({ title: "Hello", body: "## Part one\n\nSome **bold** text." }),
      ],
    });
    const { container } = render(await BlogPostPage(params("hello")));

    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent("Hello");
    expect(screen.getByRole("heading", { level: 3 })).toHaveTextContent("Part one");
    expect(container.querySelector("strong")).toHaveTextContent("bold");
    expect(screen.getByText("17 May 2024")).toBeInTheDocument();
  });

  test("an unknown slug is a 404", async () => {
    mockApi({ "/api/posts?slug=nope": [] });
    await expect(BlogPostPage(params("nope"))).rejects.toThrow("404");
  });

  test("the tab title", async () => {
    mockApi({
      "/api/posts?slug=hello": [post({ title: "Hello" })],
      "/api/posts?slug=nope": [],
    });
    expect(await generateMetadata(params("hello"))).toEqual({
      title: "Hello | FrosteAto",
    });
    expect(await generateMetadata(params("nope"))).toEqual({
      title: "Post not found",
    });
  });
});
