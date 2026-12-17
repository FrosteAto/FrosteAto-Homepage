import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import AlbumBrowser from "@/components/AlbumBrowser";
import AlbumCard from "@/components/AlbumCard";
import { album, camera, imageSource, photo } from "../fixtures";

describe("AlbumCard", () => {
  test("links to the album and shows its details", () => {
    render(
      <AlbumCard
        album={album({
          name: "Lake District",
          slug: "lake-district",
          takenAt: "2024-05-17T14:03:22+00:00",
          description: "Wet, but worth it.",
        })}
      />,
    );

    const card = screen.getByRole("link");
    expect(card).toHaveAttribute("href", "/photography/lake-district");
    expect(card).toHaveTextContent("Lake District");
    expect(card).toHaveTextContent("17 May 2024");
    expect(card).toHaveTextContent("Wet, but worth it.");
  });

  test("uses the cover photo's thumbnail", () => {
    const cover = photo({ thumbnailUrl: "/media/photos/thumbs/1.jpg" });
    render(<AlbumCard album={album({ name: "Lakes", coverPhoto: cover })} />);

    expect(imageSource(screen.getByRole("img", { name: "Lakes" }))).toEqual({
      url: "http://localhost:8000/media/photos/thumbs/1.jpg",
      optimized: false,
    });
  });

  test("without cover, date or description it is just the name", () => {
    render(<AlbumCard album={album({ name: "Lakes" })} />);

    expect(screen.getByRole("link")).toHaveTextContent(/^Lakes$/);
    expect(screen.queryByRole("img")).toBeNull();
  });
});

describe("AlbumBrowser", () => {
  const lakes = album({ name: "Lakes" });
  const city = album({ name: "City" });
  const attic = album({ name: "Attic" });

  function browser(unknownAlbums = [attic]) {
    return (
      <AlbumBrowser
        sortedAlbums={[lakes, city, attic]}
        cameraGroups={[
          { camera: camera({ name: "Canon" }), albums: [lakes, city] },
        ]}
        unknownAlbums={unknownAlbums}
      />
    );
  }
  const cardsIn = (el: HTMLElement) =>
    within(el).getAllByRole("link", { hidden: true }).map((a) => a.textContent);
  const toggle = () => screen.getByRole("checkbox", { name: "Group by camera" });

  test("starts as one flat list, in the order given", () => {
    const { container } = render(browser());

    expect(toggle()).not.toBeChecked();
    expect(cardsIn(container)).toEqual(["Lakes", "City", "Attic"]);
    expect(screen.queryByRole("group")).toBeNull();
  });

  test("grouping shows one section per camera, and one for the unknown", async () => {
    render(browser());
    await userEvent.click(toggle());

    const [canon, unknown] = screen.getAllByRole("group");
    expect(canon).toHaveTextContent("Canon (2)");
    expect(cardsIn(canon)).toEqual(["Lakes", "City"]);
    expect(unknown).toHaveTextContent("Unknown camera (1)");
    expect(cardsIn(unknown)).toEqual(["Attic"]);
  });

  test("no unknown section when every camera is known", async () => {
    render(browser([]));
    await userEvent.click(toggle());
    expect(screen.queryByText(/Unknown camera/)).toBeNull();
  });

  test("ungrouping brings the flat list back", async () => {
    const { container } = render(browser());
    await userEvent.click(toggle());
    await userEvent.click(toggle());
    expect(cardsIn(container)).toEqual(["Lakes", "City", "Attic"]);
  });
});
