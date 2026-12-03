<?php

namespace Espo\Modules\DubasShortUrl\Tools\ShortUrl;

use Espo\Core\Api\Action;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Api\ResponseWrapper;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Error;
use Espo\Core\Exceptions\NotFound;
use Espo\ORM\EntityManager;
use Slim\Psr7\Factory\ResponseFactory;

class Service implements Action
{
    public function __construct(
        private readonly EntityManager $entityManager
    ) {}

    public function process(Request $request): Response
    {
        $link = $request->getRouteParam('link');

        if (empty($link)) {
            throw new BadRequest('Wrong link.');
        }

        $record = $this->entityManager
            ->getRDBRepository('ShortUrl')
            ->where(['alias' => $link])
            ->findOne();

        if (!$record) {
            throw new NotFound("We couldn't find link.");
        }

        $expirationDate = $record->get('expirationDate');

        if (!empty($expirationDate) && date('Y-m-d') >= $expirationDate) {
            throw new Error('Link expired.');
        }

        $record->set([
            'clicks' => (int) $record->get('clicks') + 1,
            'lastUsedAt' => date('Y-m-d H:i:s'),
        ]);

        $this->entityManager->saveEntity($record);

        $location = $this->buildLocation(
            trim((string) $record->get('name')),
            $request->getQueryParams()
        );

        $response = new ResponseWrapper((new ResponseFactory())->createResponse());

        return $response
            ->setStatus(302)
            ->setHeader('Location', $location)
            ->setHeader('Cache-Control', 'no-store');
    }

    private function buildLocation(string $url, array $queryParams): string
    {
        $fragment = '';
        $hashPosition = strpos($url, '#');

        if ($hashPosition !== false) {
            $fragment = substr($url, $hashPosition);
            $url = substr($url, 0, $hashPosition);
        }

        if ($queryParams !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($queryParams);
        }

        return $url . $fragment;
    }
}
