import { render, screen } from "@testing-library/react";
import BootWindow from "@/components/BootWindow";
import EditionInfographic from "@/components/EditionInfographic";
import SkillIcon, { type SkillName } from "@/components/SkillIcon";

const base = {
  image: "/images/khione/desktop-badge.png",
  blurDataURL: "data:image/png;base64,AAAA",
  accent: "purple" as const,
};

test("BootWindow lists the editions as jump links", () => {
  render(
    <BootWindow
      tagline="A distro."
      githubHref="https://github.test/repo"
      editions={[
        { ...base, id: "desktop", name: "Desktop", role: "Gaming" },
        { ...base, id: "server", name: "Server", role: "Services" },
      ]}
    />,
  );

  expect(screen.getByText("A distro.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: /on GitHub/ })).toHaveAttribute(
    "href",
    "https://github.test/repo",
  );
  expect(
    screen.getByRole("link", { name: "Jump to Desktop edition" }),
  ).toHaveAttribute("href", "#desktop");
  expect(
    screen.getByRole("link", { name: "Jump to Server edition" }),
  ).toHaveAttribute("href", "#server");
});

test("EditionInfographic counts packages and categories itself", () => {
  const { container } = render(
    <EditionInfographic
      edition={{
        ...base,
        id: "desktop",
        name: "Desktop",
        role: "Gaming",
        de: "KDE Plasma",
        terminal: "kitty",
        size: "~16.7 GB",
        intro: "Where it began.",
        topics: [
          { title: "Games", body: "Steam." },
          { title: "Code", body: "Git." },
        ],
        packages: [
          { category: "Shell", items: ["fish", "kitty"] },
          { category: "Media", items: ["mpv", "krita", "obs"] },
          { category: "Security", items: ["audit", "aide"] },
        ],
      }}
    />,
  );
  const stat = (label: string) =>
    screen.getByText(label).previousElementSibling?.textContent;

  expect(stat("Install size")).toBe("~16.7 GB");
  expect(stat("Packages")).toBe("7");
  expect(stat("Categories")).toBe("3");
  expect(screen.getByText("KDE Plasma · kitty")).toBeInTheDocument();
  expect(screen.getByText("Games").parentElement).toHaveTextContent("Steam.");

  // Once in the single mobile column, once in the two desktop columns.
  for (const items of ["fish, kitty", "mpv, krita, obs", "audit, aide"]) {
    expect(screen.getAllByText(items)).toHaveLength(2);
  }
  // The first two categories start open, in both layouts.
  expect(container.querySelectorAll("details[open]")).toHaveLength(4);
  expect(container.querySelectorAll("details:not([open])")).toHaveLength(2);
});

test.each<[SkillName, string]>([
  ["unity", "U"],
  ["sass", "Sa"],
  ["javascript", "JS"],
  ["php", "Ph"],
  ["python", "Py"],
  ["figma", "Fi"],
])("SkillIcon %s is the badge %s", (name, letters) => {
  const { container } = render(<SkillIcon name={name} color="red" />);
  expect(container).toHaveTextContent(letters);
  expect(container.querySelector("svg")).toBeNull();
});

test("the drawn SkillIcons are all different, and take the colour given", () => {
  const drawn = (["html", "css", "sql", "react"] as const).map(
    (name) => render(<SkillIcon name={name} color="#abc123" />).container.innerHTML,
  );
  expect(new Set(drawn).size).toBe(4);
  drawn.forEach((svg) => {
    expect(svg).toMatch(/^<svg/);
    expect(svg).toContain("#abc123");
  });
});
