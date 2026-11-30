<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\StoreCompanyLogoRequest;
use App\Models\Company;
use App\Services\Organisation\CompanyLogoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logo des compagnies (étape C, M9).
 *
 * - « Ma compagnie » (/company/logo) : affichage pour tout compte de la compagnie ;
 *   import, remplacement et retrait avec settings.manage (Administrateur de compagnie).
 * - Toutes les compagnies (/companies/{id}/logo) : Super Administrateur (companies.manage).
 */
class CompanyLogoController extends Controller
{
    public function __construct(private readonly CompanyLogoService $logos) {}

    public function showOwn(Request $request): Response
    {
        return $this->logoOr404($this->ownCompany($request));
    }

    public function updateOwn(StoreCompanyLogoRequest $request): JsonResponse
    {
        return $this->stored($this->logos->store($this->ownCompany($request), $request->file('logo'), $request->user()));
    }

    public function destroyOwn(Request $request): JsonResponse
    {
        return $this->removed($this->logos->remove($this->ownCompany($request), $request->user()));
    }

    public function show(Company $company): Response
    {
        return $this->logoOr404($company);
    }

    public function update(StoreCompanyLogoRequest $request, Company $company): JsonResponse
    {
        return $this->stored($this->logos->store($company, $request->file('logo'), $request->user()));
    }

    public function destroy(Request $request, Company $company): JsonResponse
    {
        return $this->removed($this->logos->remove($company, $request->user()));
    }

    private function ownCompany(Request $request): Company
    {
        $company = $request->user()->company;
        abort_if($company === null, 404);

        return $company;
    }

    private function logoOr404(Company $company): Response
    {
        $response = $this->logos->response($company);
        abort_if($response === null, 404);

        return $response;
    }

    private function stored(Company $company): JsonResponse
    {
        return response()->json([
            'data' => ['logo_url' => $company->logoUrl(), 'own_logo_url' => $company->ownLogoUrl()],
            'message' => 'Logo enregistré.',
        ]);
    }

    private function removed(Company $company): JsonResponse
    {
        return response()->json(['data' => ['logo_url' => null, 'own_logo_url' => null], 'message' => 'Logo retiré.']);
    }
}
