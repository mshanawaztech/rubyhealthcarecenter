<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Gateway;

use Drupal\ruby_payments\SecretStore;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Shared HTTP and key handling for the gateways.
 */
abstract class GatewayBase implements GatewayInterface {

  /**
   * Constructs the gateway.
   *
   * @param \GuzzleHttp\ClientInterface $http
   *   The HTTP client.
   * @param \Drupal\ruby_payments\SecretStore $secrets
   *   The encrypted keys.
   * @param bool $live
   *   TRUE for live payments, FALSE for the gateway's test sandbox.
   */
  public function __construct(
    protected readonly ClientInterface $http,
    protected readonly SecretStore $secrets,
    protected readonly bool $live,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isConfigured(): bool {
    foreach (array_keys($this->secretFields()) as $name) {
      if (!$this->secrets->has($this->id(), $name)) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * One saved key.
   */
  protected function secret(string $name): string {
    return $this->secrets->get($this->id(), $name);
  }

  /**
   * Sends a request and decodes the JSON answer.
   *
   * @throws \RuntimeException
   *   With the gateway's message, never the keys.
   */
  protected function call(string $method, string $url, array $options = []): array {
    $options += ['timeout' => 20, 'connect_timeout' => 10, 'http_errors' => TRUE];
    try {
      $response = $this->http->request($method, $url, $options);
    }
    catch (RequestException $e) {
      $body = $e->getResponse() ? (string) $e->getResponse()->getBody() : '';
      $data = json_decode($body, TRUE);
      $message = is_array($data)
        ? (string) ($data['error']['description'] ?? $data['message'] ?? $data['code'] ?? 'refused')
        : 'refused';
      throw new \RuntimeException(sprintf('%s: %s (HTTP %d)', $this->label(), $message, $e->getResponse()?->getStatusCode() ?? 0));
    }
    catch (GuzzleException $e) {
      throw new \RuntimeException(sprintf('%s could not be reached.', $this->label()));
    }
    $data = json_decode((string) $response->getBody(), TRUE);
    return is_array($data) ? $data : [];
  }

}
