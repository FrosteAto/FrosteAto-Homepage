/** @jest-environment node */
import { groupAlbumsByCamera } from "@/lib/photography";
import type { Album, Camera } from "@/lib/api";
import { album, camera, photo } from "../fixtures";

const canon = camera({ name: "Canon" });
const nikon = camera({ name: "Nikon" });

function photoIn(a: Album, c: Camera | null, takenAt: string | null = null) {
  return photo({ album: { id: a.id, name: a.name }, camera: c, takenAt });
}
const names = (albums: Album[]) => albums.map((a) => a.name);

describe("album order", () => {
  test("newest first by the album's own date", () => {
    const old = album({ name: "Old", takenAt: "2020-01-01T12:00:00+00:00" });
    const recent = album({ name: "New", takenAt: "2024-01-01T12:00:00+00:00" });

    const { sortedAlbums } = groupAlbumsByCamera([old, recent], []);

    expect(names(sortedAlbums)).toEqual(["New", "Old"]);
  });

  test("without one, by its newest photo", () => {
    const dated = album({ name: "Dated", takenAt: "2022-01-01T12:00:00+00:00" });
    const undated = album({ name: "Undated" });

    const { sortedAlbums } = groupAlbumsByCamera(
      [dated, undated],
      [photoIn(undated, null, "2023-01-01T12:00:00+00:00")],
    );

    expect(names(sortedAlbums)).toEqual(["Undated", "Dated"]);
  });

  test("without photos either, by when it was created", () => {
    const dated = album({ name: "Dated", takenAt: "2022-01-01T12:00:00+00:00" });
    const empty = album({ name: "Empty", createdAt: "2023-01-01T12:00:00+00:00" });

    const { sortedAlbums } = groupAlbumsByCamera([dated, empty], []);

    expect(names(sortedAlbums)).toEqual(["Empty", "Dated"]);
  });

  test("the list passed in is left alone", () => {
    const albums = [
      album({ name: "Old", takenAt: "2020-01-01T12:00:00+00:00" }),
      album({ name: "New", takenAt: "2024-01-01T12:00:00+00:00" }),
    ];
    groupAlbumsByCamera(albums, []);
    expect(names(albums)).toEqual(["Old", "New"]);
  });
});

describe("camera groups", () => {
  test("an album shot on two cameras is in both groups, once each", () => {
    const a = album({ name: "Both" });
    const { cameraGroups } = groupAlbumsByCamera(
      [a],
      [photoIn(a, canon), photoIn(a, nikon), photoIn(a, canon)],
    );

    expect(
      cameraGroups.map((g) => [g.camera.name, names(g.albums)]),
    ).toEqual([
      ["Canon", ["Both"]],
      ["Nikon", ["Both"]],
    ]);
  });

  test("albums shot on the same camera share a group, newest first", () => {
    const old = album({ name: "Old", takenAt: "2020-01-01T12:00:00+00:00" });
    const recent = album({ name: "New", takenAt: "2024-01-01T12:00:00+00:00" });
    const { cameraGroups } = groupAlbumsByCamera(
      [old, recent],
      [photoIn(old, canon), photoIn(recent, canon)],
    );

    expect(cameraGroups.map((g) => names(g.albums))).toEqual([["New", "Old"]]);
  });

  test("groups follow the order of their newest album", () => {
    const old = album({ name: "Old", takenAt: "2020-01-01T12:00:00+00:00" });
    const recent = album({ name: "New", takenAt: "2024-01-01T12:00:00+00:00" });
    const { cameraGroups } = groupAlbumsByCamera(
      [old, recent],
      [photoIn(old, canon), photoIn(recent, nikon)],
    );

    expect(cameraGroups.map((g) => g.camera.name)).toEqual(["Nikon", "Canon"]);
  });

  test("albums with no known camera are kept apart", () => {
    const empty = album({ name: "Empty" });
    const untagged = album({ name: "Untagged" });
    const known = album({ name: "Known" });
    const { cameraGroups, unknownAlbums } = groupAlbumsByCamera(
      [empty, untagged, known],
      [photoIn(untagged, null), photoIn(known, canon)],
    );

    expect(names(unknownAlbums).sort()).toEqual(["Empty", "Untagged"]);
    expect(cameraGroups.flatMap((g) => names(g.albums))).toEqual(["Known"]);
  });

  test("photos outside any album are ignored", () => {
    const { cameraGroups } = groupAlbumsByCamera([], [photo({ camera: canon })]);
    expect(cameraGroups).toEqual([]);
  });
});
