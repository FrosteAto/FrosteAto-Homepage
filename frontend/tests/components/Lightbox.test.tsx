import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import FeaturedGrid from "@/components/FeaturedGrid";
import PhotoGrid from "@/components/PhotoGrid";
import type { Photo } from "@/lib/api";
import { camera, imageSource, photo, tag } from "../fixtures";

const three = () => [
  photo({ title: "One", imageUrl: "/media/photos/1.jpg" }),
  photo({ title: "Two", imageUrl: "/media/photos/2.jpg" }),
  photo({ title: "Three", imageUrl: "/media/photos/3.jpg" }),
];

const closeButton = () => screen.queryByRole("button", { name: "Close" });
const lightbox = () => within(closeButton()!.parentElement!);
const shown = () => lightbox().getByRole("img").getAttribute("alt");
const expectClosed = () =>
  waitFor(() => expect(closeButton()).not.toBeInTheDocument());

// Both grids carry their own copy of the lightbox, so both get the same tests.
describe.each([
  ["PhotoGrid", PhotoGrid],
  ["FeaturedGrid", FeaturedGrid],
])("%s lightbox", (_name, Grid) => {
  async function open(photos: Photo[], index = 0) {
    const user = userEvent.setup();
    render(<Grid photos={photos} />);
    await user.click(screen.getAllByRole("button")[index]);
    return user;
  }

  test("is closed to begin with", () => {
    render(<Grid photos={three()} />);
    expect(screen.getAllByRole("button")).toHaveLength(3);
    expect(closeButton()).not.toBeInTheDocument();
  });

  test("opens the photo clicked, at full size from the public address", async () => {
    await open(three(), 1);

    const img = lightbox().getByRole("img", { name: "Two" });
    expect(img).toHaveAttribute("src", "http://localhost:8000/media/photos/2.jpg");
  });

  test("next and previous buttons, wrapping at both ends", async () => {
    const user = await open(three());
    const press = (name: string) =>
      user.click(screen.getByRole("button", { name }));

    await press("Previous photo");
    expect(shown()).toBe("Three");
    await press("Next photo");
    expect(shown()).toBe("One");
    await press("Next photo");
    expect(shown()).toBe("Two");
  });

  test("arrow keys, wrapping at both ends", async () => {
    const user = await open(three());

    await user.keyboard("{ArrowLeft}");
    expect(shown()).toBe("Three");
    await user.keyboard("{ArrowRight}");
    expect(shown()).toBe("One");
    await user.keyboard("{ArrowRight}");
    expect(shown()).toBe("Two");
  });

  test("Escape closes it", async () => {
    const user = await open(three());
    await user.keyboard("{Escape}");
    await expectClosed();
  });

  test("the close button closes it", async () => {
    const user = await open(three());
    await user.click(closeButton()!);
    await expectClosed();
  });

  test("clicking the backdrop closes it, clicking the photo doesn't", async () => {
    const user = await open(three());

    await user.click(lightbox().getByRole("img"));
    expect(shown()).toBe("One");

    await user.click(closeButton()!.parentElement!);
    await expectClosed();
  });

  test("arrow keys do nothing while it is closed", async () => {
    const user = userEvent.setup();
    render(<Grid photos={three()} />);
    await user.keyboard("{ArrowRight}");
    expect(closeButton()).not.toBeInTheDocument();
  });

  test("shows camera and settings", async () => {
    await open([photo({ camera: camera({ name: "Canon EOS R6" }), iso: 400 })]);
    expect(lightbox().getByText("Canon EOS R6 · ISO 400")).toBeInTheDocument();
  });

  test("a photo without a title still opens, with a generic description", async () => {
    await open([photo({ title: null })]);
    expect(shown()).toBe("Photo");
  });

  test("small version: the pre-made thumbnail as is, else a resized original", () => {
    render(
      <Grid
        photos={[
          photo({ title: "Ready", thumbnailUrl: "/media/photos/thumbs/1.jpg" }),
          photo({ title: "Not yet", imageUrl: "/media/photos/2.jpg" }),
        ]}
      />,
    );

    expect(imageSource(screen.getByRole("img", { name: "Ready" }))).toEqual({
      url: "http://localhost:8000/media/photos/thumbs/1.jpg",
      optimized: false,
    });
    expect(imageSource(screen.getByRole("img", { name: "Not yet" }))).toEqual({
      url: "http://localhost:8000/media/photos/2.jpg",
      optimized: true,
    });
  });
});

test("PhotoGrid links each tag to its page", async () => {
  const user = userEvent.setup();
  render(<PhotoGrid photos={[photo({ tags: [tag({ name: "Snow" })] })]} />);
  await user.click(screen.getByRole("button"));

  expect(screen.getByRole("link", { name: "#Snow" })).toHaveAttribute(
    "href",
    "/photography/tag/snow",
  );
});

test("FeaturedGrid shows nothing at all without photos", () => {
  const { container } = render(<FeaturedGrid photos={[]} />);
  expect(container).toBeEmptyDOMElement();
});

test("FeaturedGrid has no arrows for a single photo", async () => {
  const user = userEvent.setup();
  render(<FeaturedGrid photos={[photo()]} />);
  await user.click(screen.getByRole("button"));

  expect(closeButton()).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Next photo" })).toBeNull();
  expect(screen.queryByRole("button", { name: "Previous photo" })).toBeNull();
});
