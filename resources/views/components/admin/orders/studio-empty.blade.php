@props(['title','description'=>null,'icon'=>'file'])
<div class="np-os-empty"><span class="np-os-file-icon"><x-admin.dashboard-icon :name="$icon" :size="18" /></span><div><strong>{{ $title }}</strong>@if($description)<p>{{ $description }}</p>@endif</div></div>
