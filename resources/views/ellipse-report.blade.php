<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ELLIPSE pilot · InstaFeedback AI</title>
<style>
*{box-sizing:border-box}body{font:16px/1.55 system-ui,sans-serif;color:#152944;background:#f2f6fa;margin:0}main{max-width:1060px;margin:auto;padding:3vw}header,section{padding:clamp(16px,3vw,32px);border-radius:18px;background:white;margin-bottom:20px;border:1px solid #dce4ee}header{background:#142d4a;color:white}h1,h2,p{margin:0 0 .6em}h1{font-size:clamp(24px,4vw,40px);line-height:1.15}h2{font-size:20px}small{font-weight:700;letter-spacing:.12em;color:#7de1d6}dl{display:flex;flex-wrap:wrap;gap:18px 48px;margin-bottom:0}dt{font-size:14px}dd{margin:0;font-size:28px;font-weight:700;font-variant-numeric:tabular-nums}svg{width:100%;display:block;max-width:730px;margin:auto}text{fill:#294766;font-size:14px}a{color:#1759a8}.scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:14px}td,th{padding:8px;text-align:right;border-bottom:1px solid #dee7ee;font-variant-numeric:tabular-nums}td:first-child,th:first-child{text-align:left}thead{background:#eaf1f7}tr:hover{background:#f2f8fd}footer{font-size:14px;color:#425772}section p{color:#405674}
@media print{body,header,small{background:white;color:black}main{padding:0}section,header{padding:10px}section.plot,tr{break-inside:avoid}.scroll{overflow:visible}td,th{padding:4px}svg{max-height:290px}}
</style>
<main>
<header>
<small>INSTAFEEDBACK AI &nbsp; / &nbsp; ELLIPSE PILOT</small>
<h1>How closely do the rankings match?</h1>
<p>{{ $metadata['model'] }} · Retrieval enabled · {{ $metadata['rubric'] }} · {{ $generated_at }}</p>
<dl>
<div><dt>Spearman’s ρ</dt><dd>{{ $summary['spearman'] === null ? 'Undefined' : number_format($summary['spearman'],3) }}</dd></div>
<div><dt>Paired essays</dt><dd>{{ $summary['paired'] }} / {{ $summary['total'] }}</dd></div>
<div><dt>Failed essays</dt><dd>{{ $summary['failed'] }}</dd></div>
<div><dt>Pending</dt><dd>{{ $summary['pending'] }}</dd></div>
</dl>
</header>
@php
    $graded = collect($cases)->whereNotNull('ai')->sortBy('human_rank');
    $groups = $graded->groupBy(fn($r) => $r['human'].'/'.$r['ai']);
    $n = $graded->count();
@endphp
<section class="plot">
<h2>Human ratings and AI scores</h2>
<p>ELLIPSE raters scored overall proficiency from 1 to 5. The app scored language and organisation out of 20 each. Topic labels were withheld because the assignment questions were unavailable.</p>
@if($n)
<svg viewBox="0 0 620 330" role="img" aria-label="Human ratings on the horizontal axis and AI scores on the vertical axis. All values are listed in the table below.">
@foreach(range(0,40,10) as $mark)
<path d="M65 {{ 270-6*$mark }}H585" stroke="#d4e1ee"/>
<text x="53" y="{{275-6*$mark}}" text-anchor="end">{{ $mark }}</text>
@endforeach
@foreach(range(1,5) as $rating)
<text x="{{65+130*($rating-1)}}" y="295" text-anchor="middle">{{ $rating }}</text>
@endforeach
<text text-anchor="middle" x="325" y="323">ELLIPSE Overall</text>
<text transform="translate(16 150) rotate(-90)" text-anchor="middle">AI score / 40</text>
@foreach($groups as $group)
<g transform="translate({{65+130*($group->first()['human']-1)}} {{270-6*$group->first()['ai']}})">
<circle r="{{4*sqrt(count($group))}}" fill="#036b89" fill-opacity=".72" stroke="#07496c"><title>{{count($group)}} at {{ $group->first()['human'] }} and {{ $group->first()['ai'] }}</title></circle>
</g>
@endforeach
</svg>
<p>Circle area represents the number of essays at each score pair. Hover over a point to see the count.</p>
@else
<p>No grade pairs available.</p>
@endif
</section>
@if($n>1)
<section class="plot">
<h2>Rank differences by essay</h2>
<p>Each line connects the human rank (blue circle) to the AI rank (orange square). Rank 1 is the lowest score. Tied scores share the average rank.</p>
<svg viewBox="0 0 660 {{ 56+22*$n }}" role="img" aria-label="Rank comparison sorted by human rank. Exact ranks appear below.">
@foreach(array_unique([1, (int)ceil($n/2),$n]) as $tick)
@php
    $pos=169+460*($tick-1)/($n-1);
@endphp
<path d="M{{$pos}} 30V{{36+22*$n}}" stroke="#dae4ee"/>
<text x="{{$pos}}" y="20" text-anchor="middle">{{$tick}}</text>
@endforeach
@foreach($graded as $row)
@php
    $left=169+460*($row['human_rank']-1)/($n-1);
    $right=169+460*($row['ai_rank']-1)/($n-1);
@endphp
<g transform="translate(0 {{44+22*$loop->index}})">
<text x="4" y="5">{{ $row['id'] }}</text>
<path d="M{{$left}} 0H{{$right}}" stroke="#859ab3" stroke-width="2"/>
<circle cx="{{$left}}" r="6" fill="#1055a4"/>
<rect x="{{$right-4}}" y="-4" width="8" height="8" fill="#c14b06" stroke="white"/>
</g>
@endforeach
</svg>
</section>
@endif
<section>
<h2>Case results</h2>
<p>{{ $summary['attempts'] }} attempts included {{ $summary['failed_attempts'] }} failures. Only successfully graded essays contribute to the ranks and correlation. Time includes retries.</p>
<div class="scroll"><table>
<thead><tr><th>Essay ID</th><th>Overall</th><th>AI / 40</th><th>Human rank</th><th>AI rank</th><th>Seconds</th></tr></thead>
<tbody>
@foreach($cases as $r)
<tr><td>{{ $r['id'] }}</td><td>{{ $r['human'] }}</td><td>{{ $r['ai'] ?? ($r['attempts'] ? 'Failed' : 'Pending') }}</td><td>{{ $r['human_rank'] ?? '—' }}</td><td>{{ $r['ai_rank'] ?? '—' }}</td><td>{{ $r['attempts'] ? number_format(array_sum(array_column($r['attempts'],'elapsed_ms'))/1000,1) : '—' }}</td></tr>
@endforeach
</tbody></table></div>
</section>
<footer>
<p>Spearman’s ρ is the Pearson correlation of average ranks. It is undefined with fewer than two pairs or a constant score. Positive values indicate similar ordering. This exploratory comparison cannot establish MUET scoring accuracy or agreement in marks.</p>
<p>The pilot selected ten essays from each of three overall rating ranges (1–2.5, 3–3.5 and 4–5), with 250–550 words per essay. This selection changes the score distribution and may affect correlation.</p>
<p>Adapted from Crossley et al. (2023), <a href="https://github.com/scrosseye/ELLIPSE-Corpus">ELLIPSE training corpus</a>, <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>. Selected ratings paired with local AI scores.</p>
</footer>
</main></html>
