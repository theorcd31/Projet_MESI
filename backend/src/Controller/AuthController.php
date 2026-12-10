<?php

namespace App\Controller;

use App\Exception\ApiProblemException;
use App\Http\Presenter;
use App\Service\AuditLogger;
use App\Service\AuthService;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Authentification JWT : jeton d'accès (15 min) dans la réponse, jeton de rafraîchissement
 * dans un cookie HttpOnly, SameSite=Strict, restreint au chemin /api/v1/auth.
 */
#[Route('/api/v1/auth')]
class AuthController extends ApiController
{
    public const COOKIE = 'refresh_token';
    private const CHEMIN_COOKIE = '/api/v1/auth';

    public function __construct(
        private readonly AuthService $auth,
        private readonly JWTTokenManagerInterface $jwt,
        private readonly Presenter $presenter,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('/login', name: 'auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = $this->corps($request);
        $email = $data['email'] ?? $data['username'] ?? null;
        $motDePasse = $data['password'] ?? null;
        if (!\is_string($email) || !\is_string($motDePasse) || '' === $email || '' === $motDePasse) {
            throw ApiProblemException::validation([
                ['propertyPath' => 'email', 'message' => 'L\'e-mail et le mot de passe sont obligatoires.'],
            ], 'L\'e-mail et le mot de passe sont obligatoires.');
        }

        $utilisateur = $this->auth->authentifier($email, $motDePasse);
        [$refresh, $expire] = $this->auth->creerRefreshToken($utilisateur);

        $reponse = $this->json([
            'token' => $this->jwt->create($utilisateur),
            'user' => $this->presenter->utilisateur($utilisateur),
        ]);
        $reponse->headers->setCookie($this->cookie($request, $refresh, $expire));

        return $reponse;
    }

    #[Route('/refresh', name: 'auth_refresh', methods: ['POST'])]
    public function refresh(Request $request): JsonResponse
    {
        [$utilisateur, $refresh, $expire] = $this->auth->rafraichir($request->cookies->get(self::COOKIE));

        $reponse = $this->json(['token' => $this->jwt->create($utilisateur)]);
        $reponse->headers->setCookie($this->cookie($request, $refresh, $expire));

        return $reponse;
    }

    /** Révoque le jeton de rafraîchissement et efface le cookie (accessible même avec un JWT expiré). */
    #[Route('/logout', name: 'auth_logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $u = $this->auth->revoquer($request->cookies->get(self::COOKIE));
        if ($u) {
            $this->audit->log(AuditLogger::LOGOUT, [], $u);
        }
        $reponse = new Response(null, Response::HTTP_NO_CONTENT);
        $reponse->headers->clearCookie(self::COOKIE, self::CHEMIN_COOKIE, null, $request->isSecure(), true, 'strict');

        return $reponse;
    }

    private function cookie(Request $request, string $valeur, \DateTimeImmutable $expire): Cookie
    {
        // Secure si la requête arrive en HTTPS (en local, le front passe par le proxy Vite en HTTP).
        return Cookie::create(self::COOKIE, $valeur, $expire, self::CHEMIN_COOKIE, null, $request->isSecure(), true, false, Cookie::SAMESITE_STRICT);
    }
}
