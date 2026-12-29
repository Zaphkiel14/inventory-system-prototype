<?php

namespace App\Support\Manual;

use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\CommonMark\Renderer\Block\BlockQuoteRenderer;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\Table\TableRenderer;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\HtmlRenderer;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Turns one guide into HTML plus the plain text that search reads. Raw HTML is
 * stripped. Links to other guides are left as `<a data-guide="slug">` for
 * ManualLibrary to resolve per reader.
 */
class ManualMarkdown
{
    private const IMAGE_PATTERN = '/^[a-z0-9][a-z0-9_-]*\.(png|jpe?g|webp)$/i';

    /**
     * @return array{html: string, headings: string, body: string, images: list<string>}
     */
    public function parse(string $markdown): array
    {
        $environment = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);

        foreach ([Paragraph::class, Image::class, Link::class, BlockQuote::class, Table::class] as $node) {
            $environment->addRenderer($node, $this->renderer(), 100);
        }

        $document = (new MarkdownParser($environment))->parse($markdown);
        $headings = [];
        $ids = [];
        $images = [];

        foreach ($document->iterator() as $node) {
            if ($node instanceof Heading) {
                $text = trim($this->text($node));
                $headings[] = $text;

                $base = Str::slug($text) ?: 'section';
                $id = $base;

                for ($n = 2; isset($ids[$id]); $n++) {
                    $id = $base.'-'.$n;
                }

                $ids[$id] = true;
                $node->data->set('attributes/id', $id);
            }

            if ($node instanceof Image && preg_match(self::IMAGE_PATTERN, $node->getUrl()) === 1) {
                $images[] = $node->getUrl();
            }
        }

        return [
            'html' => (new HtmlRenderer($environment))->renderDocument($document)->getContent(),
            'headings' => implode(' ', $headings),
            'body' => $this->plainText($document),
            'images' => array_values(array_unique($images)),
        ];
    }

    private function plainText(Document $document): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $this->text($document)));
    }

    private function text(Node $node): string
    {
        if ($node instanceof Text || $node instanceof Code) {
            return $node->getLiteral();
        }

        if ($node instanceof Newline) {
            return ' ';
        }

        $text = '';

        foreach ($node->children() as $child) {
            // Blocks (paragraphs, list items, table cells) are separate words.
            $text .= $this->text($child).($child instanceof AbstractBlock ? ' ' : '');
        }

        return $text;
    }

    /**
     * Returning null hands the node to CommonMark's own renderer.
     */
    private function renderer(): NodeRendererInterface
    {
        return new class($this->figure(...), $this->text(...)) implements NodeRendererInterface
        {
            public function __construct(private \Closure $figure, private \Closure $text) {}

            public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?string
            {
                if ($node instanceof Paragraph) {
                    $only = $node->firstChild();

                    return $only instanceof Image && $only->next() === null
                        ? ($this->figure)($only)
                        : null;
                }

                // A screenshot only shows as a figure of its own.
                if ($node instanceof Image) {
                    return e(($this->text)($node));
                }

                if ($node instanceof Link) {
                    return str_starts_with($node->getUrl(), 'guide:')
                        ? '<a data-guide="'.e(substr($node->getUrl(), 6)).'">'.$childRenderer->renderNodes($node->children()).'</a>'
                        : null;
                }

                if ($node instanceof Table) {
                    return '<div class="manual-table" tabindex="0" role="region" aria-label="Table">'
                        .(new TableRenderer)->render($node, $childRenderer)
                        .'</div>';
                }

                if (! $node instanceof BlockQuote) {
                    return null;
                }

                $label = $node->firstChild()?->firstChild();

                if ($label instanceof Strong && preg_match('/^(note|tip|important):?$/i', trim(($this->text)($label)), $match) === 1) {
                    return '<div class="manual-callout" data-kind="'.strtolower($match[1]).'">'
                        .$childRenderer->renderNodes($node->children())
                        .'</div>';
                }

                return (string) (new BlockQuoteRenderer)->render($node, $childRenderer);
            }
        };
    }

    private function figure(Image $image): string
    {
        $name = $image->getUrl();
        $path = config('manual.images').'/'.$name;

        if (preg_match(self::IMAGE_PATTERN, $name) !== 1 || ! is_file($path)) {
            return '';
        }

        $caption = trim($this->text($image));
        $size = getimagesize($path);
        $src = e(route('manual.image', ['image' => $name], false));
        $dimensions = $size === false ? '' : ' width="'.$size[0].'" height="'.$size[1].'"';

        return '<figure><button type="button" data-manual-shot data-src="'.$src.'" data-caption="'.e($caption).'"'
            .' aria-label="'.e('Enlarge: '.$caption).'">'
            .'<img src="'.$src.'" loading="lazy" alt="'.e($caption).'"'.$dimensions.'>'
            .'</button><figcaption>'.e($caption).'</figcaption></figure>';
    }
}
