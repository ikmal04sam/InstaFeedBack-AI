<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Provisional grading comparison · InstaFeedback AI</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#eff4f8;color:#142e45;font:16px/1.5 system-ui,sans-serif}
main{max-width:1050px;margin:auto;padding:3vw}header,section{padding:clamp(16px,3vw,32px);border-radius:18px;background:white;margin-bottom:18px;border:1px solid #dce4ee}
header{background:#142d4a;color:white}small{font-weight:700;letter-spacing:.12em;color:#7de1d6}h1,h2,p{margin:0 0 .6em}h1{font-size:clamp(24px,4vw,38px)}h2{font-size:21px}
.scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:14px;font-variant-numeric:tabular-nums}td,th{padding:8px;text-align:right;border-bottom:1px solid #dae4ed}th:first-child{text-align:left}thead{background:#eaf1f7}
svg{width:100%;max-width:780px;display:block;margin:auto}text{fill:#243f58;font-size:14px}a{color:#1759a8}footer{font-size:14px;color:#405674}
@media print{body,header,small{background:white;color:black}section,header{padding:8px}section,tr{break-inside:avoid}main{padding:0}.scroll{overflow:visible}svg{max-height:320px}td,th{padding:5px}}
</style>
@php
    $variant=$metadata['profile']==='brief-v1'?'brief':'focused';
    $profiles=['original'=>'Original',$variant=>ucfirst($variant)];
    $pairs=collect($cases)->filter(fn($r)=>isset($r['original']['ai'],$r[$variant]['ai']))->sortBy('human');
    $seconds=fn($ms)=>$ms===null?'—':number_format($ms/1000,1).' s';
    $metrics=[
        'Spearman’s ρ'=>fn($p)=>$p['rho']===null?'Undefined':number_format($p['rho'],3),
        'Median grading time'=>fn($p)=>$seconds($p['median_ms']),
        'Mean grading time'=>fn($p)=>$seconds($p['mean_ms']),
        'Under 60 seconds'=>fn($p)=>$p['under_minute'].' / '.$summary['paired'],
        'Distinct marks'=>fn($p)=>$p['distinct_marks'],
        'Score range out of 40'=>fn($p)=>$p['min']===null?'—':$p['min'].'–'.$p['max'],
        'Suggestions with a matching excerpt'=>fn($p)=>$p['matched'].' / '.$p['suggestions'],
        'Retrieval cache hits'=>fn($p)=>$p['cache_hits'],
        'Failed assessments'=>fn($p)=>$p['failed'],
    ];
@endphp
<main>
<header>
<small>INSTAFEEDBACK AI &nbsp; / &nbsp; ELLIPSE HOLDOUT</small>
<h1>Provisional grading comparison</h1>
<p>{{ $summary['paired'] }} of {{ $summary['total'] }} paired essays · {{ $metadata['model'] }} · Retrieval enabled</p>
<p>Rubric {{ $metadata['rubric'] }} · Language and organisation, 20 marks each</p>
</header>
<section>
<h2>Ranking and response time</h2>
@if($variant==='brief')
<p>This exploratory follow-up limits each feedback list to one item while retaining the original prompt and grammar evidence. It reuses the same 12 essays and original results. Comparisons of elapsed time may reflect different system load.</p>
@else
<p>The focused version uses up to six grammar findings, a shorter prompt and one item per feedback list. Both versions use the same scoring descriptors. Run order alternates by essay.</p>
@endif
<table><thead><tr><th>Measure</th><th>Original</th><th>Focused</th></tr></thead><tbody>
@foreach($metrics as $label=>$format)
<tr><th scope="row">{{ $label }}</th>@foreach($profiles as $key=>$title)<td>{{ $format($summary[$key]) }}</td>@endforeach</tr>
@endforeach
</tbody></table>
@if($summary['paired'])
<p>{{ucfirst($variant)}} grading was faster on {{ $summary['faster'] }} of {{ $summary['paired'] }} pairs. Median time saved per essay was {{ $seconds($summary['median_saved_ms']) }}.</p>
@endif
</section>
@if($pairs->count())
<section>
<h2>Scores ordered by human rating</h2>
<p>Each line connects the original mark (blue circle) and {{$variant}} mark (orange square) for one essay. Human Overall appears on the left.</p>
<svg viewBox="0 0 750 {{65+30*$pairs->count()}}" role="img" aria-label="Paired AI marks on a scale of zero to forty. Exact scores appear in the table.">
@foreach(range(0,40,5) as $mark)
<path d="M{{200+13*$mark}} 34V{{48+30*$pairs->count()}}" stroke="#d7e3ee"/>
<text x="{{200+13*$mark}}" y="22" text-anchor="middle">{{$mark}}</text>
@endforeach
@foreach($pairs as $r)
@php
    $a=200+13*$r['original']['ai'];
    $b=200+13*$r[$variant]['ai'];
@endphp
<g transform="translate(0 {{52+30*$loop->index}})">
<text x="2" y="5">{{$r['id']}}</text><text x="145" y="5">{{$r['human']}}</text>
<path d="M{{$a}} 0H{{$b}}" stroke="#889db2" stroke-width="2"/>
<circle cx="{{$a}}" r="7" fill="#1055a4"/>
<rect x="{{$b-4}}" y="-4" width="8" height="8" fill="#c14b06" stroke="white"/>
</g>
@endforeach
</svg>
</section>
@endif
<section>
<h2>Individual runs</h2>
<div class="scroll"><table>
<thead><tr><th>Essay ID</th><th>Overall</th><th>First</th>@foreach($profiles as $title)<th>{{$title}} / 40</th><th>{{$title}} time</th>@endforeach</tr></thead>
<tbody>
@foreach($cases as $case)
<tr><th scope="row">{{$case['id']}}</th><td>{{$case['human']}}</td><td>{{$profiles[$case['first']]}}</td>
@foreach($profiles as $key=>$title)
<td>{{$case[$key]['ai']??'Failed'}}</td><td>{{$seconds($case[$key]['elapsed_ms'])}}</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
</section>
<footer>
<p>Only complete pairs enter the summary except for failure counts. Spearman’s ρ uses average ranks for ties and is undefined with constant scores or fewer than two pairs. Matching an excerpt does not guarantee useful advice.</p>
<p>Four essays per Overall range (1–2.5, 3–3.5, 4–5) were held out from the original pilot. This small stratified sample measures relative ordering across different rubrics. It cannot establish MUET accuracy or isolate individual prompt changes.</p>
<p>Adapted from Crossley et al. (2023), <a href="https://github.com/scrosseye/ELLIPSE-Corpus">ELLIPSE training corpus</a>, <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>. Selected ratings paired with local model scores.</p>
</footer>
</main></html>
