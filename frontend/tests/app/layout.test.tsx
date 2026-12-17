/** @jest-environment node */
import { usePathname } from "next/navigation";
import { renderToStaticMarkup } from "react-dom/server";
import RootLayout from "@/app/layout";

jest.mock("next/navigation", () => ({ usePathname: jest.fn() }));

afterEach(() => jest.useRealTimers());

function html() {
  jest.mocked(usePathname).mockReturnValue("/");
  return renderToStaticMarkup(<RootLayout>page content</RootLayout>);
}

test("wraps the page in the nav and footer", () => {
  const page = html();
  expect(page).toMatch(/^<html lang="en-GB"/);
  expect(page).toMatch(/<header[^]*<\/header>[^]*page content[^]*<footer[^]*<\/footer>/);
});

test("the copyright year is the current one", () => {
  jest.useFakeTimers({ now: new Date("2031-06-01T12:00:00Z") });
  expect(html()).toContain("FrosteAto 2031");
});

// Runs before the page is painted, so dark mode doesn't flash white first.
describe("theme script", () => {
  function run(getItem: () => string | null) {
    const script = html().match(/<script>([^]*?)<\/script>/)![1];
    const add = jest.fn();
    new Function("localStorage", "document", script)(
      { getItem },
      { documentElement: { classList: { add } } },
    );
    return add;
  }

  test("a saved dark theme is applied", () => {
    expect(run(() => "dark")).toHaveBeenCalledWith("dark");
  });

  test.each([["light"], [null]])("saved theme %s stays light", (stored) => {
    expect(run(() => stored)).not.toHaveBeenCalled();
  });

  test("blocked storage doesn't break the page", () => {
    const blocked = () => {
      throw new Error("SecurityError");
    };
    expect(run(blocked)).not.toHaveBeenCalled();
  });
});
