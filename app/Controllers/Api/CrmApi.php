<?php

namespace App\Controllers\Api;

use CodeIgniter\HTTP\ResponseInterface;

class CrmApi extends BaseApiController
{
    public function bootstrap(): ResponseInterface
    {
        return $this->jsonOk($this->buildSnapshot());
    }
}
