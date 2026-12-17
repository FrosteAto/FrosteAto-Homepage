import { render, screen, within } from "@testing-library/react";
import RecipesPage from "@/app/recipes/page";
import RecipePage, { generateMetadata } from "@/app/recipes/[slug]/page";
import type { Recipe } from "@/lib/api";
import { imageSource, recipe, recipeCategory } from "../fixtures";
import { mockApi, mockApiError } from "../mockApi";

const params = (slug: string) => ({ params: Promise.resolve({ slug }) });

describe("/recipes", () => {
  test("groups recipes by category, in the API's category order", async () => {
    const lunch = recipeCategory({ name: "Lunch" });
    const dinner = recipeCategory({ name: "Dinner" });
    mockApi({
      "/api/recipes": [
        recipe({ title: "Ramen", category: dinner }),
        recipe({ title: "Wrap", category: lunch }),
      ],
      "/api/recipe_categories": [lunch, dinner],
    });
    render(await RecipesPage());

    expect(
      screen.getAllByRole("heading", { level: 2 }).map((h) => h.textContent),
    ).toEqual(["Lunch", "Dinner"]);
  });

  test("says so when there are no recipes", async () => {
    mockApi({ "/api/recipes": [], "/api/recipe_categories": [] });
    render(await RecipesPage());
    expect(screen.getByText(/No recipes yet/)).toBeInTheDocument();
  });

  test("says so when the API is down, instead of crashing", async () => {
    mockApiError(500);
    render(await RecipesPage());
    expect(screen.getByText(/Couldn't reach the recipe/)).toBeInTheDocument();
    expect(screen.queryByText(/No recipes yet/)).toBeNull();
  });
});

describe("/recipes/[slug]", () => {
  async function show(overrides: Partial<Recipe>) {
    mockApi({ "/api/recipes?slug=ramen": [recipe({ title: "Ramen", ...overrides })] });
    return render(await RecipePage(params("ramen")));
  }
  const section = (heading: string) =>
    within(screen.getByRole("heading", { name: heading }).closest("section")!);
  const facts = () =>
    screen
      .getAllByRole("term")
      .map((dt) => [dt.textContent, dt.nextElementSibling?.textContent]);

  test("one ingredient per line, blank lines and Windows line ends ignored", async () => {
    await show({ ingredients: "Noodles\r\n\r\n  Broth  \n" });
    expect(
      section("Ingredients").getAllByRole("listitem").map((li) => li.textContent),
    ).toEqual(["Noodles", "Broth"]);
  });

  test("numbered steps, blank lines not counted", async () => {
    await show({ steps: "Boil\n\nServe\n" });
    expect(
      section("Method").getAllByRole("listitem").map((li) => li.textContent),
    ).toEqual(["1Boil", "2Serve"]);
  });

  test("all the facts", async () => {
    await show({
      servings: "2",
      prepTime: "10 min",
      cookTime: "20 min",
      kcalPerServing: 550,
      proteinPerServing: 0,
    });
    expect(facts()).toEqual([
      ["Serves", "2"],
      ["Prep time", "10 min"],
      ["Cook time", "20 min"],
      ["Calories", "550 kcal"],
      ["Protein", "0g"],
    ]);
  });

  test("only calories when nothing else is filled in, and no empty sections", async () => {
    await show({});
    expect(facts()).toEqual([["Calories", "550 kcal"]]);
    expect(screen.queryByRole("heading", { name: "Author's notes" })).toBeNull();
    expect(screen.queryByRole("img")).toBeNull();
  });

  test("blank lines split description and notes into paragraphs", async () => {
    await show({
      description: "Warm.\n\nCheap.",
      authorNotes: "Salt it.\n\n\nTwice.",
    });
    expect(screen.getByText("Warm.")).toBeInTheDocument();
    expect(screen.getByText("Cheap.")).toBeInTheDocument();
    expect(section("Author's notes").getByText("Salt it.")).toBeInTheDocument();
    expect(section("Author's notes").getByText("Twice.")).toBeInTheDocument();
  });

  test("the photo goes through the image optimizer", async () => {
    await show({ imageUrl: "/media/recipes/1.jpg" });
    expect(imageSource(screen.getByRole("img", { name: "Ramen" }))).toEqual({
      url: "http://localhost:8000/media/recipes/1.jpg",
      optimized: true,
    });
  });

  test("an unknown slug is a 404", async () => {
    mockApi({ "/api/recipes?slug=nope": [] });
    await expect(RecipePage(params("nope"))).rejects.toThrow("404");
  });

  test("the tab title", async () => {
    mockApi({
      "/api/recipes?slug=ramen": [recipe({ title: "Ramen" })],
      "/api/recipes?slug=nope": [],
    });
    expect(await generateMetadata(params("ramen"))).toEqual({
      title: "Ramen | FrosteAto",
    });
    expect(await generateMetadata(params("nope"))).toEqual({
      title: "Recipe not found",
    });
  });
});
