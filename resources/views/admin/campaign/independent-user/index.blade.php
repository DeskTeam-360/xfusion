<x-admin-layout>
    <div class="container full-container py-5" x-data="{}" @refresh-page.window="location.reload()">
        <div style="display:flex;flex-direction:column;gap:1.5rem">

            {{-- Header --}}
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem">
                <div style="display:flex;align-items:center;gap:1rem">
                    <div style="width:3.25rem;height:3.25rem;border-radius:999px;display:flex;align-items:center;justify-content:center;font-weight:700;color:#fff;background:linear-gradient(135deg,#1e2a52,#5f9a3f)">{{ collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?' }}</div>
                    <div>
                        <h1 class="text-dark dark:text-white" style="margin:0;font-size:1.4rem;font-weight:700;line-height:1.2">Access of {{ $name }}</h1>
                        <div class="text-muted dark:text-darklink" style="font-size:.85rem">{{ $email }}</div>
                    </div>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <a href="{{ route('user.detail', $id) }}" class="btn btn-light-primary text-nowrap">User detail</a>
                    <a href="{{ route('user.index') }}" class="btn-outline-primary inline-flex items-center gap-1.5">Back to users</a>
                </div>
            </div>

            {{-- Add access --}}
            <section class="card shadow-md">
                <div class="card-body">
                    <h2 class="text-dark dark:text-white" style="margin:0 0 .15rem;font-size:1.1rem;font-weight:600">Add access</h2>
                    <p class="text-muted dark:text-darklink" style="margin:0 0 1rem;font-size:.85rem">Pick one or more. They are saved for this person and sent to Keap when the person is connected to it.</p>
                    <livewire:add-tag-to-user :user-id="$id" />
                </div>
            </section>

            {{-- Current access --}}
            <section class="card shadow-md">
                <div class="card-body">
                    <div style="display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:.5rem;margin-bottom:1rem">
                        <h2 class="text-dark dark:text-white" style="margin:0;font-size:1.1rem;font-weight:600">Current access <span style="margin-left:.4rem;padding:.1rem .6rem;border-radius:999px;font-size:.78rem;font-weight:700;background:#e0e7ff;color:#3730a3">{{ count($rows) }}</span></h2>
                    </div>

                    @if($repeats > 0)
                        <x-admin.alert type="info">{{ $repeats }} {{ \Illuminate\Support\Str::plural('entry', $repeats) }} in this person's list repeat an access they already have. Each access is shown once here.</x-admin.alert>
                    @endif

                    @if(count($rows) === 0)
                        <div style="padding:2.5rem 1rem;text-align:center">
                            <div style="font-size:1.05rem;font-weight:600" class="text-dark dark:text-white">No access yet</div>
                            <p class="text-muted dark:text-darklink" style="margin:.35rem 0 0;font-size:.9rem">Use "Add access" above to give this person their first one.</p>
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table style="width:100%;border-collapse:collapse;font-size:.88rem">
                                <thead>
                                    <tr style="border-bottom:2px solid #e5e7eb">
                                        <th class="text-muted dark:text-darklink" style="text-align:left;padding:.65rem .75rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;width:5rem">Tag</th>
                                        <th class="text-muted dark:text-darklink" style="text-align:left;padding:.65rem .75rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em">Access</th>
                                        <th class="text-muted dark:text-darklink" style="text-align:left;padding:.65rem .75rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em">Description</th>
                                        <th class="text-muted dark:text-darklink" style="text-align:right;padding:.65rem .75rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;white-space:nowrap">Applied</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($rows as $row)
                                        <tr style="border-bottom:1px solid #f3f4f6">
                                            <td style="padding:.7rem .75rem;vertical-align:top"><span style="padding:.1rem .55rem;border-radius:.4rem;font-size:.78rem;font-weight:600;background:#f3f4f6;color:#374151;font-variant-numeric:tabular-nums">#{{ $row['id'] }}</span></td>
                                            <td class="text-dark dark:text-white" style="padding:.7rem .75rem;vertical-align:top;font-weight:600;overflow-wrap:anywhere">{{ $row['name'] }}</td>
                                            <td class="text-muted dark:text-darklink" style="padding:.7rem .75rem;vertical-align:top">{{ $row['description'] ?: '—' }}</td>
                                            <td style="padding:.7rem .75rem;vertical-align:top;text-align:right;white-space:nowrap">
                                                @if($row['applied_at'])
                                                    <span class="text-dark dark:text-white">{{ \Carbon\Carbon::parse($row['applied_at'])->format('d M Y') }}</span>
                                                    <span class="text-muted dark:text-darklink" style="font-size:.78rem">{{ \Carbon\Carbon::parse($row['applied_at'])->format('H:i') }}</span>
                                                @else
                                                    <span class="text-muted dark:text-darklink" title="No date was stored when this access was given">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>
        </div>
    </div>
</x-admin-layout>
