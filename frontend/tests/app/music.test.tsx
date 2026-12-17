import { render, screen } from "@testing-library/react";
import MusicPage from "@/app/music/page";
import { imageSource, musicAlbum } from "../fixtures";
import { mockApi, mockApiError } from "../mockApi";

test("a released album links to Bandcamp in a new tab", async () => {
  mockApi({
    "/api/music_albums": [
      musicAlbum({
        title: "First Light",
        description: "Ambient.",
        bandcampUrl: "https://a.bandcamp.test/first-light",
        coverImageUrl: "/media/music-covers/1.jpg",
      }),
    ],
  });
  render(await MusicPage());

  const card = screen.getByRole("link", { name: /First Light/ });
  expect(card).toHaveAttribute("href", "https://a.bandcamp.test/first-light");
  expect(card).toHaveAttribute("target", "_blank");
  expect(card).toHaveAttribute("rel", "noopener noreferrer");
  expect(card).toHaveTextContent("Ambient.");
  expect(card).not.toHaveTextContent("Coming soon");
  expect(imageSource(screen.getByRole("img", { name: "First Light" })).url).toBe(
    "http://localhost:8000/media/music-covers/1.jpg",
  );
});

test("an unreleased album is marked as coming soon and isn't a link", async () => {
  mockApi({ "/api/music_albums": [musicAlbum({ title: "Next One" })] });
  render(await MusicPage());

  expect(screen.getByText("Next One")).toBeInTheDocument();
  expect(screen.getByText("Coming soon")).toBeInTheDocument();
  expect(screen.getByText("Cover coming soon")).toBeInTheDocument();
  expect(screen.queryByRole("link", { name: /Next One/ })).toBeNull();
});

test("says so when there are no albums", async () => {
  mockApi({ "/api/music_albums": [] });
  render(await MusicPage());
  expect(screen.getByText(/Nothing released yet/)).toBeInTheDocument();
});

test("says so when the API is down, instead of crashing", async () => {
  mockApiError(500);
  render(await MusicPage());
  expect(screen.getByText(/Couldn't reach the music/)).toBeInTheDocument();
  expect(screen.queryByText(/Nothing released yet/)).toBeNull();
});
