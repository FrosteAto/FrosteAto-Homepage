import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import PhotoGrid from "@/components/PhotoGrid";
import { getPhotos } from "@/lib/api";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  return { title: `#${slug} | Photography` };
}

export default async function PhotoTagPage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  const photos = await getPhotos({ tagSlug: slug });
  // Tag links only ever come from a photo's own tags, so an empty result
  // means a made-up slug - answer 404 rather than a soft-200 empty page.
  if (photos.length === 0) notFound();

  return (
    <main className="mx-auto flex w-full max-w-page flex-1 flex-col gap-6 px-4 py-10 sm:px-6">
      <div>
        <Link href="/photography" className="text-sm text-link">
          &larr; All albums
        </Link>
        <h1 className="mt-2 font-[family-name:var(--font-heading)] text-4xl">
          #{slug}
        </h1>
      </div>

      <PhotoGrid photos={photos} />
    </main>
  );
}
