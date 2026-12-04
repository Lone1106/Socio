<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Base of all Socio controllers. Who may open a page is checked before the controller runs
 * (App\Filters\PageAccess); actions that need more rights than the page check them themselves.
 */
abstract class BaseController extends Controller
{
    protected Auth $auth;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->auth = service('auth');
    }

    /** Redirect to a page (with the cookies set while handling this request). */
    protected function redirectTo(string $page, array $params = []): RedirectResponse
    {
        return redirect()->to(url($page, $params))->withCookies();
    }

    /**
     * Validate $data with CodeIgniter's Validation. $rules: field => ['rules' => …, 'errors' => [rule => message]].
     * Returns the errors (field => first message), [] if everything is valid.
     */
    protected function validationErrors(array $data, array $rules): array
    {
        service('validation')->reset();

        return $this->validateData($data, $rules) ? [] : $this->validator->getErrors();
    }

    /** The same for uploads: validates the request's files with CodeIgniter's file rules (uploaded, max_size …). */
    protected function uploadErrors(array $rules): array
    {
        service('validation')->reset();

        return $this->validate($rules) ? [] : $this->validator->getErrors();
    }

    /** Rules for a new password and its repetition, with the app's messages. */
    protected static function passwordRules(string $confirmField, bool $optional = false): array
    {
        $tooShort = t('The password must be at least {min} characters long.', ['min' => Auth::MIN_PASSWORD_LENGTH]);

        return [
            'rules'  => ($optional ? 'permit_empty|' : '') . 'min_length[' . Auth::MIN_PASSWORD_LENGTH . "]|matches[{$confirmField}]",
            'errors' => ['min_length' => $tooShort, 'matches' => t('The passwords do not match.')],
        ];
    }

    protected function isPost(): bool
    {
        return $this->request->getMethod() === 'POST';
    }
}
