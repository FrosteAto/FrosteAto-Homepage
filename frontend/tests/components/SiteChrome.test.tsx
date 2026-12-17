import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { usePathname } from "next/navigation";
import Footer from "@/components/Footer";
import Nav from "@/components/Nav";
import ThemeToggle from "@/components/ThemeToggle";

jest.mock("next/navigation", () => ({ usePathname: jest.fn() }));

const at = (path: string) => jest.mocked(usePathname).mockReturnValue(path);

describe("Nav", () => {
  // The underline is the only element inside a nav link.
  const underlined = () =>
    screen
      .getAllByRole("link")
      .filter((a) => a.childElementCount > 0)
      .map((a) => a.textContent);

  test("links to every section", () => {
    at("/");
    render(<Nav />);
    expect(
      screen.getAllByRole("link").map((a) => a.getAttribute("href")),
    ).toEqual([
      "/",
      "/software",
      "/khione",
      "/photography",
      "/music",
      "/recipes",
      "/blog",
    ]);
  });

  test.each([
    ["/", "Home"],
    ["/software", "Software Development"],
    ["/photography/tag/snow", "Photography"],
    ["/blog/hello-world", "Blog"],
  ])("at %s only %s is underlined", (path, label) => {
    at(path);
    render(<Nav />);
    expect(underlined()).toEqual([label]);
  });

  test("the mobile menu opens, and closes again", async () => {
    at("/");
    render(<Nav />);
    const button = screen.getByRole("button", { name: "Toggle navigation" });
    const lists = () => screen.getAllByRole("list");
    expect(button).toHaveAttribute("aria-expanded", "false");
    expect(lists()).toHaveLength(1);

    await userEvent.click(button);
    expect(button).toHaveAttribute("aria-expanded", "true");
    expect(within(lists()[1]).getAllByRole("link")).toHaveLength(7);

    await userEvent.click(button);
    expect(button).toHaveAttribute("aria-expanded", "false");
    await waitFor(() => expect(lists()).toHaveLength(1));
  });

  test("picking a page from the mobile menu closes it", async () => {
    at("/");
    render(<Nav />);
    const button = screen.getByRole("button", { name: "Toggle navigation" });
    await userEvent.click(button);

    const [, menu] = screen.getAllByRole("list");
    // Stop the browser from following the link; jsdom can't navigate.
    menu.addEventListener("click", (e) => e.preventDefault(), { capture: true });
    await userEvent.click(within(menu).getByRole("link", { name: "Blog" }));

    expect(button).toHaveAttribute("aria-expanded", "false");
  });
});

describe("Footer", () => {
  test.each([
    ["/", /more than you are/],
    ["/software", /commit no mistakes/],
    ["/khione", /only impossible/],
    ["/photography/lake-district", /Seize the time/],
    ["/music", /I know Hamlet/],
    ["/blog/hello-world", /No being is so important/],
    ["/recipes", /Earl Grey/],
    ["/no-such-page", /more than you are/],
  ])("%s has its own quote", (path, quote) => {
    at(path);
    render(<Footer year={2031} />);
    expect(screen.getByText(quote)).toBeInTheDocument();
  });

  test("has the year and named contact links", () => {
    at("/");
    render(<Footer year={2031} />);

    expect(screen.getByText(/FrosteAto 2031/)).toBeInTheDocument();
    const href = (name: string) =>
      screen.getByRole("link", { name }).getAttribute("href");
    expect(href("GitHub")).toMatch(/^https:\/\/github\.com\//);
    expect(href("LinkedIn")).toMatch(/^https:\/\/www\.linkedin\.com\//);
    expect(href("Email")).toMatch(/^mailto:.+@.+/);
  });
});

describe("ThemeToggle", () => {
  const root = document.documentElement;
  beforeEach(() => {
    root.className = "";
    localStorage.clear();
  });

  test("switches to dark and back, remembering each choice", async () => {
    render(<ThemeToggle />);
    const button = screen.getByRole("button", { name: "Toggle color theme" });

    await userEvent.click(button);
    expect(root).toHaveClass("dark");
    expect(localStorage.getItem("theme")).toBe("dark");

    await userEvent.click(button);
    expect(root).not.toHaveClass("dark");
    expect(localStorage.getItem("theme")).toBe("light");
  });

  test("leaves the other classes on the page alone", async () => {
    root.className = "font-variables";
    render(<ThemeToggle />);
    await userEvent.click(screen.getByRole("button"));
    expect(root).toHaveClass("font-variables", "dark");
  });
});
