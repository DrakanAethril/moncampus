<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Service\Wall\WallLabelInk;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the wall's templates draw differently at its public address, /wall/{code} (App\Controller\
 * Wall\PublicController) - the same canvas and the same open card serve both sides:
 *
 * - `wall_public_page()` - is this page the public one: no copy elsewhere, no file, no moderation;
 * - `wall_path()` - a gesture's address: `app_wall_card_update` inside, its twin
 *   `app_public_wall_card_update` there. A gesture with no twin is one the page must not draw;
 * - `wall_author_name()` / `wall_person_name()` - a full name inside, « Prénom N. » for whoever passes by, like a
 *   public live contest;
 * - `wall_label_ink()` - the ink that reads on a label's colour, wherever the label is drawn.
 */
final class WallExtension extends AbstractExtension
{
    private const string PUBLIC_PREFIX = 'app_public_wall_';

    public function __construct(
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('wall_public_page', $this->isPublicPage(...)),
            new TwigFunction('wall_path', $this->path(...)),
            new TwigFunction('wall_author_name', $this->authorName(...)),
            new TwigFunction('wall_person_name', $this->personName(...)),
            new TwigFunction('wall_label_ink', WallLabelInk::on(...)),
        ];
    }

    public function isPublicPage(): bool
    {
        $route = $this->requests->getCurrentRequest()?->attributes->get('_route');

        return \is_string($route) && str_starts_with($route, self::PUBLIC_PREFIX);
    }

    /** @param array<string, int|string|null> $parameters */
    public function path(string $route, array $parameters = []): string
    {
        if (!$this->isPublicPage()) {
            return $this->urls->generate($route, $parameters);
        }

        $code = $this->requests->getCurrentRequest()?->attributes->get('code');

        return $this->urls->generate(self::PUBLIC_PREFIX.substr($route, \strlen('app_wall_')), [...$parameters, 'code' => $code]);
    }

    public function authorName(WallCard|WallComment $written): ?string
    {
        return null === $written->getAuthor() ? $written->getAuthorName() : $this->personName($written->getAuthor());
    }

    /** Never the login at the public address: an account without a name there is its initials, or nothing. */
    public function personName(User $person): string
    {
        return $this->isPublicPage()
            ? $person->getShortDisplayName() ?? $person->getInitials() ?? ''
            : $person->getDisplayName() ?? $person->getUsername();
    }
}
