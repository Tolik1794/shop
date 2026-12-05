<?php

namespace App\Controller\Admin;

use App\Entity\Store;
use App\Manager\OperatingEntryManager;
use App\Form\Admin\Type\OperatingEntryType;
use App\Service\Dashboard\OperatingReport;
use DateTimeImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{DateType,FormType,IntegerType,NumberType};
use Symfony\Component\Form\{FormError,FormFactoryInterface};
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('dashboard.financial')]
final class OperatingReportController extends AbstractController
{
    #[Route('/admin/store/{store_id}/profit/{id}/complete', name: 'admin_store_profit_complete', methods: ['POST'])]
    #[IsGranted('dashboard.costs.manage')]
    public function complete(Request $request, #[MapEntity(id: 'store_id')] Store $store, int $id,
        OperatingEntryManager $manager): Response
    {
        $this->denyAccessUnlessGranted('store.view', $store);
        if (!$this->isCsrfTokenValid('complete-cost-'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $date = $request->request->getString('paidOn');
        $paidOn = $date === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $rawMinutes = $request->request->getString('actualMinutes');
        $minutes = $rawMinutes === '' ? null : filter_var($rawMinutes, FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
        if (($date !== '' && (!$paidOn || $paidOn->format('Y-m-d') !== $date)) || $minutes === false) {
            throw $this->createNotFoundException();
        }
        if (!$manager->complete($store, $id, $request->request->getInt('version'), $paidOn, $minutes)) {
            throw new ConflictHttpException();
        }
        return $this->redirectToRoute('admin_store_profit', ['store_id'=>$store->getId()] + $request->query->all());
    }

    #[Route('/admin/store/{store_id}/profit', name: 'admin_store_profit', methods: ['GET','POST'])]
    public function report(Request $request, #[MapEntity(id: 'store_id')] Store $store, OperatingReport $report,
        FormFactoryInterface $forms, OperatingEntryManager $manager, TranslatorInterface $translator): Response
    {
        $this->denyAccessUnlessGranted('store.view', $store);
        $plan = $forms->createNamedBuilder('plan', FormType::class, null, ['method' => 'GET', 'csrf_protection' => false]);
        foreach (['from' => 'From', 'to' => 'To'] as $name => $label) {
            $plan->add($name, DateType::class, ['label' => $label, 'input' => 'datetime_immutable', 'required' => false]);
        }
        foreach (['price'=>'Unit selling price','cost'=>'Unit FIFO cost','variable'=>'Variable expense per sale',
            'fixed'=>'Fixed expenses for period','produced'=>'Planned production units','sold'=>'Planned sales units',
            'productionMinutes'=>'Minutes per produced unit','saleMinutes'=>'Minutes per sale','fixedMinutes'=>'Fixed active minutes'] as $name => $label) {
            $plan->add($name, in_array($name,['price','cost','variable','fixed'],true) ? NumberType::class : IntegerType::class,
                ['label'=>$label,'required'=>false,'constraints'=>[new Assert\Range(min:0,max:999999999)]]);
        }
        $plan = $plan->getForm();
        if ($request->query->has('plan')) {
            $plan->submit($request->query->all('plan'));
        }
        $input = !$plan->isSubmitted() || !$plan->isValid() ? [] : $plan->getData();
        $to = $input['to'] ?? new DateTimeImmutable('today');
        $from = $input['from'] ?? $to->modify('-29 days');
        $form = $this->createForm(OperatingEntryType::class);
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted('dashboard.costs.manage');
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                if ($manager->record($store, $form->getData())) {
                    return $this->redirectToRoute('admin_store_profit', ['store_id'=>$store->getId()] + $request->query->all());
                }
                $form->addError(new FormError($translator->trans('Check expense or work fields and store references.')));
            }
        }
        return $this->render('admin/store/profit.html.twig', ['form'=>$form,'plan'=>$plan,'projection'=>$report->plan($input),
            'period'=>$report->period($store,min($from,$to),max($from,$to)->modify('+1 day')), 'from'=>min($from,$to),'to'=>max($from,$to)]);
    }
}
