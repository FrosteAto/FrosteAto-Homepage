/** @jest-environment node */
import { groupRecipesByCategory } from "@/lib/recipes";
import { recipe, recipeCategory } from "../fixtures";

const lunch = recipeCategory({ name: "Lunch" });
const dinner = recipeCategory({ name: "Dinner" });

test("groups follow the category order, not the recipe order", () => {
  const { categoryGroups } = groupRecipesByCategory(
    [
      recipe({ title: "Ramen", category: dinner }),
      recipe({ title: "Wrap", category: lunch }),
      recipe({ title: "Curry", category: dinner }),
    ],
    [lunch, dinner],
  );

  expect(
    categoryGroups.map((g) => [g.category.name, g.recipes.map((r) => r.title)]),
  ).toEqual([
    ["Lunch", ["Wrap"]],
    ["Dinner", ["Ramen", "Curry"]],
  ]);
});

test("empty categories are left out", () => {
  const { categoryGroups } = groupRecipesByCategory(
    [recipe({ category: dinner })],
    [lunch, dinner],
  );
  expect(categoryGroups.map((g) => g.category.name)).toEqual(["Dinner"]);
});

test("recipes without a category are returned separately", () => {
  const loose = recipe({ title: "Toast", category: null });
  expect(groupRecipesByCategory([loose], [lunch])).toEqual({
    categoryGroups: [],
    uncategorized: [loose],
  });
});
