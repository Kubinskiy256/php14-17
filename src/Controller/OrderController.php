<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Order;
use App\Entity\OrderFile;
use App\Form\OrderType;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/order')]
final class OrderController extends AbstractController
{
    #[Route(name: 'app_order_index', methods: ['GET'])]
    public function index(OrderRepository $orderRepository): Response
    {
        return $this->render('order/list.html.twig', [
            'orders' => $orderRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_order_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $order = new Order();
        $client = $this->getUser();

        if ($client instanceof Client) {
            $order->setClient($client);
        }

        $form = $this->createForm(OrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedFiles = $form->get('uploadedFiles')->getData();

            if ($uploadedFiles) {
                foreach ($uploadedFiles as $uploadedFile) {
                    $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                    $safeFilename = $slugger->slug($originalFilename);
                    $newFilename = $safeFilename . '-' . uniqid() . '.' . $uploadedFile->guessExtension();

                    try {
                        $uploadedFile->move(
                            $this->getParameter('kernel.project_dir') . '/public/uploads/orders',
                            $newFilename
                        );

                        $orderFile = new OrderFile();
                        $orderFile->setFilePath('/uploads/orders/' . $newFilename);
                        $orderFile->setOrder($order);
                        $order->addFile($orderFile);
                    } catch (FileException) {
                        $this->addFlash('error', 'Ошибка при загрузке файла: ' . $uploadedFile->getClientOriginalName());
                    }
                }
            }

            $entityManager->persist($order);
            $entityManager->flush();

            $this->addFlash('success', 'Заказ успешно создан!');
            return $this->redirectToRoute('app_profile');
        }

        return $this->render('order/new.html.twig', [
            'order' => $order,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'app_order_show', methods: ['GET'])]
    public function show(Order $order): Response
    {
        $user = $this->getUser();
        if ($order->getClient() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('order/show.html.twig', [
            'order' => $order,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_order_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Order $order,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger
    ): Response {
        $user = $this->getUser();
        if ($order->getClient() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(OrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedFiles = $form->get('uploadedFiles')->getData();

            if ($uploadedFiles) {
                foreach ($uploadedFiles as $uploadedFile) {
                    $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                    $safeFilename = $slugger->slug($originalFilename);
                    $newFilename = $safeFilename . '-' . uniqid() . '.' . $uploadedFile->guessExtension();

                    try {
                        $uploadedFile->move(
                            $this->getParameter('kernel.project_dir') . '/public/uploads/orders',
                            $newFilename
                        );

                        $orderFile = new OrderFile();
                        $orderFile->setFilePath('/uploads/orders/' . $newFilename);
                        $orderFile->setOrder($order);
                        $order->addFile($orderFile);
                    } catch (FileException) {
                        $this->addFlash('error', 'Ошибка при загрузке файла: ' . $uploadedFile->getClientOriginalName());
                    }
                }
            }

            $entityManager->flush();

            $this->addFlash('success', 'Заказ успешно обновлён!');
            return $this->redirectToRoute('app_profile');
        }

        return $this->render('order/edit.html.twig', [
            'order' => $order,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete-file/{fileId}', name: 'app_order_delete_file', methods: ['POST'])]
    public function deleteFile(
        Request $request,
        Order $order,
        int $fileId,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getUser();
        if ($order->getClient() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete-file-' . $fileId, $request->request->get('_token'))) {
            $file = $entityManager->getRepository(OrderFile::class)->find($fileId);

            if ($file && $file->getOrder() === $order) {
                $filePath = $this->getParameter('kernel.project_dir') . '/public' . $file->getFilePath();
                if (file_exists($filePath)) {
                    unlink($filePath);
                }

                $entityManager->remove($file);
                $entityManager->flush();

                $this->addFlash('success', 'Файл удалён.');
            }
        }

        return $this->redirectToRoute('app_order_edit', ['id' => $order->getId()]);
    }

    #[Route('/{id}', name: 'app_order_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        Order $order,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getUser();
        if ($order->getClient() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete' . $order->getId(), $request->request->get('_token'))) {
            foreach ($order->getFiles() as $file) {
                $filePath = $this->getParameter('kernel.project_dir') . '/public' . $file->getFilePath();
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            $entityManager->remove($order);
            $entityManager->flush();

            $this->addFlash('success', 'Заказ удалён.');
        }

        return $this->redirectToRoute('app_profile');
    }

    #[Route('/{id}/download/{fileId}', name: 'app_order_download_file', methods: ['GET'])]
    public function downloadFile(
        Order $order,
        int $fileId,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getUser();
        if ($order->getClient() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $file = $entityManager->getRepository(OrderFile::class)->find($fileId);

        if (!$file || $file->getOrder() !== $order) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $filePath = $this->getParameter('kernel.project_dir') . '/public' . $file->getFilePath();

        if (!file_exists($filePath)) {
            throw $this->createNotFoundException('Файл не найден на диске.');
        }

        return $this->file($filePath);
    }

    #[Route('/export-excel', name: 'app_order_export_excel', methods: ['GET'])]
    public function exportExcel(OrderRepository $orderRepository): StreamedResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $orders = $orderRepository->findAll();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['ID заказа', 'Клиент', 'Блюда', 'Кол-во блюд', 'Файлы']
        ], null, 'A1');

        $row = 2;
        foreach ($orders as $order) {
            $dishes = $order->getDish()->map(fn($dish) => $dish->getName())->toArray();
            $files = $order->getFiles()->map(fn($file) => basename($file->getFilePath()))->toArray();

            $sheet->setCellValue('A' . $row, $order->getId());
            $sheet->setCellValue('B' . $row, $order->getClient()?->getName() ?? '—');
            $sheet->setCellValue('C' . $row, implode(', ', $dishes));
            $sheet->setCellValue('D' . $row, count($dishes));
            $sheet->setCellValue('E' . $row, implode(', ', $files) ?: '—');

            $row++;
        }

        $response = new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="orders.xlsx"');

        return $response;
    }
}