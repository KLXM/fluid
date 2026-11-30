<?php

namespace Klxm\Fluid\Seo;

/** Data of the page head; null = not set */
final class PageMeta
{
    /**
     * @param string|null $title title of the page (og:title)
     * @param string|null $documentTitle complete title of the browser tab
     * @param string|null $image media pool file or absolute URL
     * @param string|null $url canonical absolute URL
     * @param array<string, string> $alternates language code (or x-default) => absolute URL
     * @param array<string, string> $tags further tags: key => HTML, from code only; keys as in YREWRITE_SEO_TAGS
     */
    public function __construct(
        public ?string $title = null,
        public ?string $documentTitle = null,
        public ?string $siteName = null,
        public ?string $description = null,
        public ?string $image = null,
        public ?string $imageAlt = null,
        public ?string $imageType = null,
        public ?int $imageWidth = null,
        public ?int $imageHeight = null,
        public string $type = 'website',
        public ?string $url = null,
        public ?string $locale = null,
        public array $alternates = [],
        public string $robots = 'index, follow',
        public ?int $published = null,
        public ?int $modified = null,
        public array $tags = [],
    ) {}

    /** Takes over the values set in $other */
    public function merge(self $other): static
    {
        foreach (['title', 'documentTitle', 'siteName', 'description', 'image', 'imageAlt', 'imageType', 'imageWidth', 'imageHeight', 'url', 'locale', 'published', 'modified'] as $k) {
            if (null !== $other->$k && '' !== $other->$k) {
                $this->$k = $other->$k;
            }
        }
        if (null !== $other->title && '' !== $other->title && null === $other->documentTitle) {
            $this->documentTitle = null;   // the tab title of the page does not fit the new title
        }
        if ('website' !== $other->type) {
            $this->type = $other->type;
        }
        $this->tags = [...$this->tags, ...$other->tags];

        return $this;
    }

    public function indexable(): bool
    {
        return !str_contains($this->robots, 'noindex');
    }
}
