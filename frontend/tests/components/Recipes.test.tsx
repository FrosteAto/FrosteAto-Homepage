import { render, screen, within } from "@testing-library/react";
import RecipeBrowser from "@/components/RecipeBrowser";
import RecipeCard from "@/components/RecipeCard";
import { imageSource, recipe, recipeCategory } from "../fixtures";

describe("RecipeCard", () => {
  const facts = () =>
    screen.getAllByRole("listitem").map((li) => li.textContent);

  test("links to the recipe and lists its facts", () => {
    render(
      <RecipeCard
        recipe={recipe({
          title: "Miso Ramen",
          slug: "miso-ramen",
          servings: "2",
          prepTime: "10 min",
          cookTime: "20 min",
          kcalPerServing: 550,
          proteinPerServing: 32,
        })}
      />,
    );

    expect(screen.getByRole("link")).toHaveAttribute("href", "/recipes/miso-ramen");
    expect(screen.getByText("Miso Ramen")).toBeInTheDocument();
    expect(facts()).toEqual([
      "2 servings",
      "Prep 10 min",
      "Cook 20 min",
      "550 kcal",
      "32g protein",
    ]);
  });

  test("leaves out what isn't filled in", () => {
    render(<RecipeCard recipe={recipe({ kcalPerServing: 550 })} />);
    expect(facts()).toEqual(["550 kcal"]);
    expect(screen.queryByRole("img")).toBeNull();
  });

  test("zero protein is a real value, not a missing one", () => {
    render(<RecipeCard recipe={recipe({ proteinPerServing: 0 })} />);
    expect(facts()).toContain("0g protein");
  });

  test("the photo goes through the image optimizer", () => {
    render(
      <RecipeCard
        recipe={recipe({ title: "Ramen", imageUrl: "/media/recipes/1.jpg" })}
      />,
    );
    expect(imageSource(screen.getByRole("img", { name: "Ramen" }))).toEqual({
      url: "http://localhost:8000/media/recipes/1.jpg",
      optimized: true,
    });
  });
});

describe("RecipeBrowser", () => {
  const lunch = {
    category: recipeCategory({ name: "Lunch", slug: "lunch" }),
    recipes: [recipe({ title: "Wrap" }), recipe({ title: "Soup" })],
  };
  const dinner = {
    category: recipeCategory({ name: "Dinner", slug: "dinner" }),
    recipes: [recipe({ title: "Ramen" })],
  };
  const toast = recipe({ title: "Toast" });

  test("one open section per category, plus one for the rest", () => {
    render(<RecipeBrowser categoryGroups={[lunch, dinner]} uncategorized={[toast]} />);

    const sections = screen.getAllByRole("group");
    expect(
      sections.map((s) => within(s).getByRole("heading").textContent),
    ).toEqual(["Lunch", "Dinner", "Uncategorized"]);
    sections.forEach((s) => expect(s).toHaveAttribute("open"));
    expect(within(sections[0]).getAllByRole("link")).toHaveLength(2);
    expect(within(sections[2]).getByRole("link")).toHaveTextContent("Toast");
  });

  test("every jump link leads to a section that exists", () => {
    const { container } = render(
      <RecipeBrowser categoryGroups={[lunch, dinner]} uncategorized={[toast]} />,
    );

    const links = within(
      screen.getByRole("navigation", { name: "Jump to category" }),
    ).getAllByRole("link");
    expect(links.map((a) => a.textContent)).toEqual([
      "Lunch2",
      "Dinner1",
      "Uncategorized1",
    ]);
    links.forEach((a) =>
      expect(container.querySelector(a.getAttribute("href")!)).not.toBeNull(),
    );
  });

  test.each([
    ["one category", [lunch], []],
    ["only uncategorized recipes", [], [toast]],
  ])("no jump links with %s", (_name, categoryGroups, uncategorized) => {
    render(
      <RecipeBrowser categoryGroups={categoryGroups} uncategorized={uncategorized} />,
    );
    expect(screen.getAllByRole("group")).toHaveLength(1);
    expect(screen.queryByRole("navigation")).toBeNull();
  });
});
