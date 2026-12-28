<?php

namespace MichaelKaefer\AdminGeneratorBundle\Object;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Lets the create, edit and delete actions return to the list page (with its page and filter) they were opened from.
 */
final readonly class ReturnTo
{
    public const string PARAMETER = 'returnTo';

    public function __construct(private RequestStack $requestStack)
    {
    }

    /**
     * The route parameters to append to links on the current page, if it is a list.
     *
     * @return array<string, string>
     */
    public function parameters(): array
    {
        $request = $this->requestStack->getMainRequest();

        if ('admin_generator_list' !== $request?->attributes->get('_route')) {
            return [];
        }

        return [self::PARAMETER => $request->getRequestUri()];
    }

    /**
     * The validated return URL of the request, or null.
     */
    public function get(Request $request): ?string
    {
        $returnTo = $request->query->getString(self::PARAMETER);

        // Only local paths, to prevent open redirects ("//host" and "/\host" are treated as other hosts by browsers)
        return 1 === \preg_match('#^/(?![/\\\\])[^\x00-\x20]*$#D', $returnTo) ? $returnTo : null;
    }
}
