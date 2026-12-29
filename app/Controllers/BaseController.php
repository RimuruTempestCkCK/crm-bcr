<?php

namespace App\Controllers;

use App\Libraries\Workflow;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

abstract class BaseController extends Controller
{
    /**
     * @var CLIRequest|IncomingRequest
     */
    protected $request;

    /**
     * @var list<string>
     */
    protected $helpers = ['url', 'form', 'html'];

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
    }

    protected function roleFolder(): string
    {
        return match (Workflow::normalizeRole((string) session()->get('user_role'))) {
            Workflow::ROLE_ADMIN   => 'admin',
            Workflow::ROLE_SALES   => 'sales',
            Workflow::ROLE_SM      => 'sm',
            Workflow::ROLE_GM      => 'gm',
            Workflow::ROLE_DM      => 'dm',
            Workflow::ROLE_COO     => 'coo',
            Workflow::ROLE_DIREKSI => 'direksi',
            Workflow::ROLE_FINANCE => 'finance',
            default                => 'sales',
        };
    }

    protected function requirePageRoles(array $allowedRoles): ?ResponseInterface
    {
        $role = Workflow::normalizeRole((string) session()->get('user_role'));
        $norm = array_map(static fn (string $r): string => Workflow::normalizeRole($r), $allowedRoles);
        if (! in_array($role, $norm, true)) {
            return redirect()->to('/' . $this->roleFolder() . '/dashboard')->with('error', 'Anda tidak memiliki akses ke halaman tersebut.');
        }

        return null;
    }
}
