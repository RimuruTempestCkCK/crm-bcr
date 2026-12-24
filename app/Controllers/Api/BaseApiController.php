<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\SchemaEnsurer;
use App\Libraries\Workflow;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

abstract class BaseApiController extends BaseController
{
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        SchemaEnsurer::ensure();
    }

    protected function input(): array
    {
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            $json = $this->request->getJSON(true);
            if (is_array($json)) {
                return $json;
            }
        }

        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }

        $raw = $this->request->getRawInput();

        return is_array($raw) ? $raw : [];
    }

    protected function currentUser(): array
    {
        return [
            'id'       => (int) session()->get('user_id'),
            'name'     => (string) session()->get('user_name'),
            'username' => (string) session()->get('user_username'),
            'role'     => Workflow::normalizeRole((string) session()->get('user_role')),
        ];
    }

    protected function currentRole(): string
    {
        return $this->currentUser()['role'];
    }

    protected function isAdmin(): bool
    {
        return $this->currentRole() === Workflow::ROLE_ADMIN;
    }

    protected function isSales(): bool
    {
        return $this->currentRole() === Workflow::ROLE_SALES;
    }

    protected function jsonOk(array $data = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(array_merge([
            'ok'        => true,
            'csrf_hash' => csrf_hash(),
        ], $data));
    }

    protected function jsonError(string $message, int $status = 400, array $extra = []): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(array_merge([
            'ok'        => false,
            'message'   => $message,
            'csrf_hash' => csrf_hash(),
        ], $extra));
    }

    protected function requireRoles(array $allowedRoles, string $message = 'Anda tidak memiliki izin untuk aksi ini.'): ?ResponseInterface
    {
        $role = $this->currentRole();
        $norm = array_map(static fn (string $r): string => Workflow::normalizeRole($r), $allowedRoles);
        if (! in_array($role, $norm, true)) {
            return $this->jsonError($message, 403);
        }

        return null;
    }
}
