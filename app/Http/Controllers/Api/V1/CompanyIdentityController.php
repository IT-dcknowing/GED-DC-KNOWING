<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\StoreCompanyStampRequest;
use App\Http\Requests\Companies\UpdateCompanyIdentityRequest;
use App\Http\Resources\CompanyIdentityResource;
use App\Models\Company;
use App\Services\Organisation\CompanyLogoService;
use App\Services\Organisation\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fiche d'identité de l'organisation (02/12/2026).
 *
 * - « Mon organisation » (/company/identity, /company/stamp) : Administrateur de la compagnie
 *   (settings.manage). Le cachet n'est jamais servi aux autres comptes.
 * - Toutes les organisations (/companies/{id}/stamp) : Super Administrateur (companies.manage) ;
 *   le reste de la fiche passe par le module Compagnies.
 */
class CompanyIdentityController extends Controller
{
    public function __construct(
        private readonly CompanyService $companies,
        private readonly CompanyLogoService $images,
    ) {}

    public function show(Request $request): CompanyIdentityResource
    {
        return new CompanyIdentityResource($this->ownCompany($request));
    }

    public function update(UpdateCompanyIdentityRequest $request): JsonResponse
    {
        $company = $this->companies->updateIdentity($this->ownCompany($request), $request->validated(), $request->user());

        return (new CompanyIdentityResource($company))->additional(['message' => 'Fiche d\'identité enregistrée.'])->response();
    }

    public function showOwnStamp(Request $request): Response
    {
        return $this->stampOr404($this->ownCompany($request));
    }

    public function updateOwnStamp(StoreCompanyStampRequest $request): JsonResponse
    {
        return $this->stored($this->images->store($this->ownCompany($request), $request->file('stamp'), $request->user(), 'stamp'), true);
    }

    public function destroyOwnStamp(Request $request): JsonResponse
    {
        $this->images->remove($this->ownCompany($request), $request->user(), 'stamp');

        return $this->removed();
    }

    public function showStamp(Company $company): Response
    {
        return $this->stampOr404($company);
    }

    public function updateStamp(StoreCompanyStampRequest $request, Company $company): JsonResponse
    {
        return $this->stored($this->images->store($company, $request->file('stamp'), $request->user(), 'stamp'), false);
    }

    public function destroyStamp(Request $request, Company $company): JsonResponse
    {
        $this->images->remove($company, $request->user(), 'stamp');

        return $this->removed();
    }

    private function ownCompany(Request $request): Company
    {
        $company = $request->user()->company;
        abort_if($company === null, 404);

        return $company;
    }

    private function stampOr404(Company $company): Response
    {
        $response = $this->images->response($company, 'stamp');
        abort_if($response === null, 404);

        return $response;
    }

    private function stored(Company $company, bool $own): JsonResponse
    {
        return response()->json([
            'data' => ['stamp_url' => $own ? $company->ownStampUrl() : $company->stampUrl()],
            'message' => 'Cachet enregistré.',
        ]);
    }

    private function removed(): JsonResponse
    {
        return response()->json(['data' => ['stamp_url' => null], 'message' => 'Cachet retiré.']);
    }
}
