<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;

class CampaignController extends Controller
{
    public function index()
    {
        return view('admin.campaign.index');
    }

    public function create_company()
    {
        return view('admin.campaign.company.create');
    }

    public function create()
    {
        return view('admin.campaign.create');
    }

    public function edit(string $id)
    {
        return view('admin.campaign.edit', compact('id'));
    }

    public function create_independent_user($id)
    {
        return view('admin.campaign.independent-user.create', compact('id'));
    }

    /**
     * The access (Keap tags) a person has. Their list can name the same tag twice and has no date for some
     * entries, so it is shown once per tag; the number of repeats is told to the reader.
     */
    public function listTag($id)
    {
        $user = User::with('meta')->findOrFail($id);
        $meta = $user->meta;

        $ids = array_values(array_filter(explode(';', (string) ($meta->where('meta_key', '=', 'access_tags')->first()?->meta_value ?? '')), 'strlen'));
        $applied = explode(';', (string) ($meta->where('meta_key', '=', 'keap_tags_applies')->first()?->meta_value ?? ''));

        $tags = \App\Models\Tag::query()->whereIn('id', array_unique($ids))->get()->keyBy('id');

        $rows = [];
        $listed = 0;
        foreach ($ids as $index => $tagId) {
            $tag = $tags->get((int) $tagId);
            if ($tag === null) {
                continue; // the tag was deleted
            }
            $listed++;
            $date = ($applied[$index] ?? '') !== '' ? $applied[$index] : null;
            if (! isset($rows[$tag->id])) {
                $rows[$tag->id] = ['id' => $tag->id, 'name' => $tag->name, 'description' => $tag->description, 'applied_at' => $date];
            } elseif ($rows[$tag->id]['applied_at'] === null) {
                $rows[$tag->id]['applied_at'] = $date;
            }
        }

        $name = trim(($meta->where('meta_key', '=', 'first_name')->first()?->meta_value ?? '').' '.($meta->where('meta_key', '=', 'last_name')->first()?->meta_value ?? ''));

        return view('admin.campaign.independent-user.index', [
            'id' => $id,
            'name' => $name !== '' ? $name : (string) $user->display_name,
            'email' => (string) $user->user_email,
            'rows' => array_values($rows),
            'repeats' => $listed - count($rows),
        ]);
    }
}
