<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route(path: '/admin/login', name: 'admin_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route(path: '/admin/logout', name: 'admin_logout')]
    public function logout(): never
    {
        // The `logout` key in security.yaml intercepts this route before the
        // body ever runs - this method just needs to exist for the route.
        throw new \LogicException('This should never be reached.');
    }

    /**
     * Caddy asks this (forward_auth) before it passes on any admin request,
     * so a signed-out stranger's request body never reaches PHP. Public in
     * access_control so a failed check doesn't save this URL as the place
     * to land after logging in.
     */
    #[Route(path: '/admin/session-check', name: 'admin_session_check', methods: ['GET'])]
    public function sessionCheck(): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return new Response(null, Response::HTTP_NO_CONTENT);
        }

        return $this->redirectToRoute($this->isGranted('IS_AUTHENTICATED_2FA_IN_PROGRESS') ? '2fa_login' : 'admin_login');
    }
}
