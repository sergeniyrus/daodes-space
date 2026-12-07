<?php

namespace App\\Console\\Commands;

use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Carbon\\Carbon;
use Dompdf\\Dompdf;
use GuzzleHttp\\Client;
use Illuminate\\Support\\Facades\\Log;

class ProcessOffers extends Command
{
    protected $signature = 'offers:process';
    protected $description = 'Process offers based on voting results every 1 minute';

    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {
        $offerId = null;

        try {
            $now = Carbon::now('UTC');

            $offers = DB::table('offers')
                ->where('state', 2)
                ->whereNotNull('start_vote')
                ->get();

            // Ничего не журналируем, если предложений для обработки нет.
            foreach ($offers as $offer) {
                $offerId = $offer->id;

                $startVoteTime = Carbon::parse($offer->start_vote)->setTimezone('UTC');
                $secondsElapsed = $startVoteTime->diffInSeconds($now);
                $hoursElapsed = round($secondsElapsed / 3600, 2);

                $totalUsers = DB::table('users')
                    ->whereNotIn('id', [1, 2])
                    ->count();

                $counts = DB::table('offer_votes')
                    ->select(DB::raw('vote, COUNT(*) as count'))
                    ->where('offer_id', $offerId)
                    ->groupBy('vote')
                    ->get();

                $za = 0;
                $no = 0;

                foreach ($counts as $count) {
                    switch ($count->vote) {
                        case 1:
                            $za = (int) $count->count;
                            break;
                        case 2:
                            $no = (int) $count->count;
                            break;
                    }
                }

                $totalVotes = $za + $no;
                $abstentions = max(0, $totalUsers - $totalVotes);

                $za_percentage = $totalUsers > 0 ? ($za * 100) / $totalUsers : 0;
                $no_percentage = $totalUsers > 0 ? ($no * 100) / $totalUsers : 0;
                $vozd_percentage = $totalUsers > 0 ? ($abstentions * 100) / $totalUsers : 0;

                $za_percentage = round($za_percentage, 2);
                $no_percentage = round($no_percentage, 2);
                $vozd_percentage = round($vozd_percentage, 2);

                if ($hoursElapsed > 72 || $za_percentage > 50 || $no_percentage > 50) {
                    $newState = null;

                    if ($za_percentage > 50) {
                        $newState = 4;
                    } elseif ($no_percentage > 50) {
                        $newState = 5;
                    } elseif ($hoursElapsed > 72) {
                        $newState = $za_percentage >= $no_percentage ? 4 : 5;
                    }

                    if ($newState !== null) {
                        DB::table('offers')
                            ->where('id', $offerId)
                            ->update(['state' => $newState]);

                        $pdfFilePath = $this->createPdf(
                            $offer,
                            $za_percentage,
                            $no_percentage,
                            $vozd_percentage
                        );

                        $ipfsCid = null;

                        if ($pdfFilePath) {
                            $ipfsCid = $this->uploadToIPFS($pdfFilePath, $offerId);
                        }

                        $context = [
                            'offer_id' => $offerId,
                            'votes_for' => $za,
                            'votes_against' => $no,
                            'abstentions' => $abstentions,
                            'total_users' => $totalUsers,
                            'for_percent' => $za_percentage,
                            'against_percent' => $no_percentage,
                            'abstentions_percent' => $vozd_percentage,
                            'hours_elapsed' => $hoursElapsed,
                            'decision' => $newState === 4 ? 'accepted' : 'rejected',
                            'state' => $newState,
                            'pdf_status' => $pdfFilePath ? 'created' : 'failed',
                            'ipfs_status' => $ipfsCid ? 'uploaded' : 'failed',
                            'pdf_ipfs_cid' => $ipfsCid,
                        ];

                        if ($pdfFilePath && $ipfsCid) {
                            Log::channel('offers')->info('Offer finalized successfully', $context);
                        } else {
                            Log::channel('offers')->error('Offer finalized with PDF/IPFS failure', $context);
                        }
                    }
                }
            }
        } catch (\\Throwable $e) {
            Log::channel('offers')->error('Offers processing failed', [
                'offer_id' => $offerId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function createPdf($offer, $za_percentage, $no_percentage, $vozd_percentage)
    {
        try {
            $comments = DB::table('comments_offers')
                ->where('offer_id', $offer->id)
                ->get()
                ->map(function ($comment) {
                    return (object) [
                        'author' => DB::table('users')->where('id', $comment->user_id)->value('name'),
                        'content' => $comment->text,
                    ];
                });

            $votes = DB::table('offer_votes')
                ->where('offer_id', $offer->id)
                ->get()
                ->map(function ($vote) {
                    return (object) [
                        'user' => DB::table('users')->where('id', $vote->user_id)->value('name'),
                        'vote' => $vote->vote,
                    ];
                });

            $dompdf = new Dompdf();
            $dompdf->loadHtml(view('pdf.offer', [
                'offer' => $offer,
                'za_percentage' => $za_percentage,
                'no_percentage' => $no_percentage,
                'vozd_percentage' => $vozd_percentage,
                'comments' => $comments,
                'votes' => $votes,
            ])->render());

            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $pdfFilePath = storage_path('app/public/offer_' . $offer->id . '.pdf');
            file_put_contents($pdfFilePath, $dompdf->output());

            return $pdfFilePath;
        } catch (\\Throwable $e) {
            return null;
        }
    }

    private function uploadToIPFS($filePath, $offerId)
    {
        $client = new Client(['base_uri' => 'https://daodes.space']);

        if (!file_exists($filePath)) {
            return null;
        }

        try {
            $response = $client->request('POST', '/api/v0/add', [
                'multipart' => [
                    [
                        'name' => 'file',
                        'contents' => fopen($filePath, 'r'),
                        'filename' => basename($filePath),
                    ],
                ],
            ]);

            $data = json_decode($response->getBody()->getContents(), true);

            if (isset($data['Hash'])) {
                DB::table('offers')
                    ->where('id', $offerId)
                    ->update(['pdf_ipfs_cid' => $data['Hash']]);

                return $data['Hash'];
            }

            return null;
        } catch (\\Throwable $e) {
            return null;
        }
    }
}
