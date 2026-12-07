<?php

namespace Database\Seeders;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseCategory;
use App\Models\KnowledgeBaseRevision;
use App\Models\KnowledgeBaseTag;
use App\Models\User;
use App\Services\KnowledgeBaseContentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KnowledgeBaseSampleSeeder extends Seeder
{
    /**
     * Idempotent sample content; run with db:seed --class=KnowledgeBaseSampleSeeder.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Sample Knowledge Base content cannot be seeded in production.');
        }

        $author = User::query()->where('role', 'Super Admin')->where('is_approved', true)->orderBy('id')->first();

        if (! $author) {
            throw new RuntimeException('An approved Super Admin is required to seed sample articles.');
        }

        $categories = collect([
            'Getting Started',
            'Accounts & Security',
            'Attendance & Leave',
            'IT Support',
            'Hardware & Inventory',
        ])->mapWithKeys(fn (string $name): array => [
            $name => KnowledgeBaseCategory::firstOrCreate(['name' => $name])->id,
        ]);

        $tagNames = [
            'Quick Start',
            'Search',
            'Password',
            'MFA',
            'Attendance',
            'Leave',
            'IT Concern',
            'Troubleshooting',
            'Hardware',
            'Asset Inventory',
            'Security',
            'Maintenance',
        ];

        $tags = collect($tagNames)->mapWithKeys(fn (string $name): array => [
            $name => KnowledgeBaseTag::firstOrCreate(['name' => $name])->id,
        ]);

        foreach ($this->articles() as $data) {
            if (KnowledgeBaseArticle::query()->whereHas(
                'revisions',
                fn ($query) => $query->where('title', $data['title'])
            )->exists()) {
                continue;
            }

            DB::transaction(function () use ($author, $categories, $tags, $data): void {
                $now = now();
                $article = KnowledgeBaseArticle::create(['owner_id' => $author->id]);
                $revision = KnowledgeBaseRevision::create([
                    'article_id' => $article->id,
                    'number' => 1,
                    'title' => $data['title'],
                    'summary' => $data['summary'],
                    'body' => app(KnowledgeBaseContentService::class)->sanitize($data['body']),
                    'type' => $data['type'],
                    'category_id' => $categories[$data['category']],
                    'category_name' => $data['category'],
                    'created_by' => $author->id,
                    'status' => 'approved',
                    'submitted_by' => $author->id,
                    'submitted_at' => $now,
                    'reviewed_by' => $author->id,
                    'reviewed_at' => $now,
                ]);
                $revision->tags()->sync(collect($data['tags'])->mapWithKeys(
                    fn (string $name): array => [$tags[$name] => ['name' => $name]]
                )->all());
                $article->update([
                    'current_revision_id' => $revision->id,
                    'published_revision_id' => $revision->id,
                ]);
            });
        }
    }

    /**
     * Sample articles written with the same markup the rich text editor produces.
     *
     * @return list<array{title: string, summary: string, type: string, category: string, tags: list<string>, body: string}>
     */
    private function articles(): array
    {
        return [
            [
                'title' => 'Finding answers in the Knowledge Base',
                'summary' => 'Search and filter articles to find the guidance you need.',
                'type' => 'how_to',
                'category' => 'Getting Started',
                'tags' => ['Quick Start', 'Search'],
                'body' => $this->body([
                    $this->heading('Search for a topic')
                        .$this->paragraph('Open <b>Knowledge Base</b> from the sidebar. Enter a few specific words in the search box, then apply category, article type, or tag filters to narrow the results.'),
                    $this->heading('Get better results')
                        .$this->listing('ul', [
                            'Search for the name of the task or the error message you see.',
                            'Try a shorter phrase if the first search has no matches.',
                            'Open the article and check its summary and instructions before following them.',
                            'Bookmark useful articles so you can find them again from your saved list.',
                        ]),
                    $this->paragraph('If you cannot find an answer, contact the team responsible for the topic and include what you searched for.'),
                ]),
            ],
            [
                'title' => 'Resetting your account password',
                'summary' => 'Use the sign-in recovery flow and protect your account afterward.',
                'type' => 'how_to',
                'category' => 'Accounts & Security',
                'tags' => ['Password', 'Security'],
                'body' => $this->body([
                    $this->heading('Reset your password')
                        .$this->listing('ol', [
                            'Open the application sign-in page.',
                            'Select the password recovery option and enter the email address associated with your account.',
                            'Follow the instructions sent to your company email and choose a new, unique password.',
                            'Return to the application and sign in with the new password.',
                        ]),
                    $this->paragraph('The recovery message may take a few minutes to arrive. Check your junk folder, then contact an administrator if you no longer have access to your company email or did not request the reset.'),
                    $this->paragraph('Never share a password or recovery link with another person.'),
                ]),
            ],
            [
                'title' => 'Troubleshooting two-factor sign-in',
                'summary' => 'Check common causes when a two-factor code is rejected.',
                'type' => 'troubleshooting',
                'category' => 'Accounts & Security',
                'tags' => ['MFA', 'Troubleshooting', 'Security'],
                'body' => $this->body([
                    $this->heading('If your verification code is not accepted')
                        .$this->listing('ul', [
                            'Check that you are using the newest code; codes expire quickly.',
                            'Confirm your phone or authenticator device has the correct date and time.',
                            'If you have more than one authenticator entry, use the one associated with this application.',
                            'Do not repeatedly share or send verification codes to anyone, including support staff.',
                        ]),
                    $this->paragraph('If you changed or lost your device, contact an administrator through the approved support channel. Include your account email and a description of the issue, but never include a password or one-time code.'),
                ]),
            ],
            [
                'title' => 'Checking an attendance record',
                'summary' => 'Review an attendance entry and report a discrepancy promptly.',
                'type' => 'faq',
                'category' => 'Attendance & Leave',
                'tags' => ['Attendance'],
                'body' => $this->body([
                    $this->heading('What should I check?')
                        .$this->paragraph('Open your attendance records in the application and review the date, recorded times, and any displayed status. Compare the entry with the time you actually worked and the instructions for your location.'),
                    $this->heading('If something looks wrong')
                        .$this->paragraph('Record the affected date and explain the discrepancy to your supervisor or HR using the established correction process. Include relevant details, such as whether the issue affected clock-in, clock-out, or both.'),
                    $this->paragraph('Do not submit a second attendance entry to try to correct the first one unless your supervisor or HR directs you to do so.'),
                ]),
            ],
            [
                'title' => 'Submitting a leave request',
                'summary' => 'Prepare the dates and details needed for a leave request.',
                'type' => 'how_to',
                'category' => 'Attendance & Leave',
                'tags' => ['Leave'],
                'body' => $this->body([
                    $this->heading('Before you submit')
                        .$this->paragraph('Confirm the leave type, requested dates, and any supporting information required by your team’s policy. Check the request carefully for overlapping dates or an incorrect return date.'),
                    $this->heading('Submit and follow up')
                        .$this->paragraph('Use the leave-request workflow in the application, complete the required fields, and submit the request for review. Check its status in the application and respond if HR or your approver asks for clarification.'),
                    $this->paragraph('Submitting a request does not by itself mean it has been approved. Follow your team’s existing notice and handoff procedures while it is under review.'),
                ]),
            ],
            [
                'title' => 'Reporting an IT concern',
                'summary' => 'Give IT the details needed to investigate a technical issue.',
                'type' => 'how_to',
                'category' => 'IT Support',
                'tags' => ['IT Concern', 'Troubleshooting'],
                'body' => $this->body([
                    $this->heading('Include useful details')
                        .$this->paragraph('When submitting an IT concern in the application, describe:')
                        .$this->listing('ul', [
                            'What you were trying to do and what happened instead.',
                            'The approximate time the issue started and whether it is still occurring.',
                            'The device or application involved, including an asset identifier if available.',
                            'Any exact error text and the troubleshooting steps you already tried.',
                        ]),
                    $this->paragraph('Attach a screenshot only when it is safe to do so. Hide passwords, verification codes, customer information, and other sensitive data first. Use the urgent support channel defined by your team for issues that prevent critical work.'),
                ]),
            ],
            [
                'title' => 'Troubleshooting a workstation that will not start',
                'summary' => 'Perform safe startup checks and basic workstation care.',
                'type' => 'troubleshooting',
                'category' => 'Hardware & Inventory',
                'tags' => ['Troubleshooting', 'Hardware', 'Maintenance'],
                'body' => $this->body([
                    $this->heading('Safe checks')
                        .$this->listing('ol', [
                            'Confirm the power cable is firmly connected to the workstation and a known working outlet or approved power strip.',
                            'Check that the monitor is powered on and connected to the correct input.',
                            'Disconnect nonessential peripherals and try starting the workstation once more.',
                            'Make sure external ventilation openings are clear; do not insert objects or open the device.',
                            'Note any lights, sounds, or error messages.',
                        ]),
                    $this->paragraph('Do not open the computer case, bypass electrical protections, or repeatedly power-cycle a device that smells hot or shows signs of damage. Stop and report the issue to IT with the workstation’s asset identifier and the checks you completed.'),
                ]),
            ],
            [
                'title' => 'Finding a computer or station asset record',
                'summary' => 'Use the inventory details to identify the right device.',
                'type' => 'how_to',
                'category' => 'Hardware & Inventory',
                'tags' => ['Asset Inventory', 'Search'],
                'body' => $this->body([
                    $this->heading('Locate the record')
                        .$this->paragraph('Open the relevant computer or station inventory page and search using the asset identifier when possible. A device name or station label can help narrow the results if you do not have the identifier.'),
                    $this->heading('Confirm it is the right device')
                        .$this->paragraph('Compare the displayed location and available hardware details with the physical device. If the record is missing or the details do not match, send IT the asset label, location, and the fields that appear incorrect.'),
                    $this->paragraph('Do not change inventory details unless your role grants that permission and you have verified the replacement information.'),
                ]),
            ],
            [
                'title' => 'Reporting damaged or missing equipment',
                'summary' => 'Document an equipment issue so the inventory record can be updated.',
                'type' => 'how_to',
                'category' => 'Hardware & Inventory',
                'tags' => ['Hardware', 'Asset Inventory', 'IT Concern'],
                'body' => $this->body([
                    $this->heading('What to report')
                        .$this->paragraph('Submit an IT concern with the device’s asset identifier, its last known location, and a concise description of the damage or when it was last seen. Include the date you noticed the issue and any steps already taken to keep the device safe.'),
                    $this->paragraph('If equipment may be unsafe to use, stop using it and notify your supervisor or IT promptly. Do not attempt repairs or discard the equipment unless IT instructs you to do so.'),
                    $this->paragraph('IT can verify the report and update the inventory record through the normal process.'),
                ]),
            ],
            [
                'title' => 'Recognizing and reporting suspicious messages',
                'summary' => 'Avoid interacting with unexpected links or attachments and alert IT.',
                'type' => 'faq',
                'category' => 'Accounts & Security',
                'tags' => ['Security', 'IT Concern'],
                'body' => $this->body([
                    $this->heading('Warning signs')
                        .$this->paragraph('Be cautious with unexpected requests for passwords, verification codes, payments, or urgent account changes. Check the sender and destination of links carefully; a familiar display name does not prove a message is genuine.'),
                    $this->heading('What to do')
                        .$this->listing('ul', [
                            'Do not open unexpected attachments, follow suspicious links, or reply with sensitive information.',
                            'Report the message through your organization’s established security or IT process.',
                            'If you already interacted with it, contact IT promptly and explain what you clicked or shared.',
                        ]),
                    $this->paragraph('Do not forward suspicious content broadly. Follow your organization’s incident-handling instructions.'),
                ]),
            ],
        ];
    }

    /**
     * Join sections with a blank line, as pressing Enter twice does in the editor.
     *
     * @param  list<string>  $sections
     */
    private function body(array $sections): string
    {
        return implode('<div><br></div>', $sections);
    }

    private function heading(string $text): string
    {
        return '<div><span style="font-size: 14pt;"><b>'.$text.'</b></span></div>';
    }

    private function paragraph(string $html): string
    {
        return '<div>'.$html.'</div>';
    }

    /**
     * @param  list<string>  $items
     */
    private function listing(string $tag, array $items): string
    {
        return "<$tag>".implode('', array_map(fn (string $item): string => "<li>$item</li>", $items))."</$tag>";
    }
}
