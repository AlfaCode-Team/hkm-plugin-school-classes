<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\Pageflow\Http\PageflowResponder;
use Plugins\SchoolClasses\Application\Services\ClassRegisterService;

/**
 * Pageflow (SPA) controller for the two class pages on the admin surface.
 *
 * Both pages are READ-ONLY and take their whole state from the query string
 * (`?class=` on the register), so there is no JSON API alongside them: a page
 * that changes nothing has nothing to post to.
 *
 * The read model is INTERNAL ({@see ClassRegisterService} is bound with
 * bindInternal). This controller reaches it through the owning module's scope,
 * which ExecuteStage supplies with makeInScope, and nothing outside the module
 * can resolve it.
 */
final class ClassesFlowController
{
    public function __construct(
        private readonly PageflowResponder $pageflow,
        private readonly ClassRegisterService $register,
    ) {}

    /** GET /classes — component "Classes/Catalogue" on the admin surface. */
    public function catalogue(Request $request): Response
    {
        $page = $this->register->cataloguePage($request->string('class', ''));

        return $this->pageflow->render($request, 'Classes/Catalogue', 'admin', [
            'page' => $page->toArray(),
        ]);
    }

    /** GET /classes/grants — component "Classes/Grants" on the admin surface. */
    public function grants(Request $request): Response
    {
        return $this->pageflow->render($request, 'Classes/Grants', 'admin', [
            'page' => $this->register->grantsPage()->toArray(),
        ]);
    }
}
