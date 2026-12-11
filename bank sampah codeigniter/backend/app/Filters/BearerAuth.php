<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class BearerAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $header = $request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+([A-Za-z0-9]+)/', $header, $matches)) {
            return $this->unauthorized();
        }

        $token = db_connect()->table('personal_access_tokens')
            ->where('token', hash('sha256', $matches[1]))
            ->get()
            ->getRowArray();

        if (! $token || (! empty($token['expires_at']) && strtotime($token['expires_at']) < time())) {
            return $this->unauthorized();
        }

        $user = db_connect()->table('users')->where('id', $token['tokenable_id'])->get()->getRowArray();
        if (! $user) {
            return $this->unauthorized();
        }

        db_connect()->table('personal_access_tokens')
            ->where('id', $token['id'])
            ->update(['last_used_at' => date('Y-m-d H:i:s')]);

        $request->user = $user;
    }

    private function unauthorized(): ResponseInterface
    {
        return service('response')->setStatusCode(401)->setJSON(['error' => 'Sesi masuk tidak valid atau telah berakhir.']);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
