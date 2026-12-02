{block name="inner_body"}

<form method="post" enctype="multipart/form-data" id="fileUploadForm">
	<div class="sticky-top bg-body-tertiary" style="z-index: 1000;">
		<ul class="nav nav-tabs">
		{foreach from=$D.R.FileModules item="kMOD"}
			{$MOD = $D.MODULE.D[$kMOD]}
			<li class="nav-item" onclick="$('#gallery_upload').removeClass('invisible'); $('input[name=\'R[activeModuleId]\']').val('{$kMOD}');">
				<a class="nav-link position-relative" href="#{$kMOD}"  data-bs-toggle="tab">{$kMOD} 
				{if $MOD.FILE.COUNT > 0}
				<span class="badge rounded-pill bg-danger">
					{$MOD.FILE.COUNT}
				</span>
				{/if}
				</a>
			</li>
		{/foreach}
		</ul>
	</div>
	<div id="gallery_upload" class="tab-content p-3 border border-top-0 invisible" >
		<input type="hidden" name="R[ACTION]" value='upload'>
		<input type="hidden" name="R[activeModuleId]" value='' data-upload-context>
		<div class="row g-2 align-items-end">
			<div class="col-md">
				<label class="form-label" for="file_{md5('file')}"><i class="fa-solid fa-upload"></i> {i18n key="file_upload_label"}</label>
				{capture assign="fileUploadHelp"}{i18n key="file_upload_help"}{/capture}
				{input p=['type'=>'fileinput', 'name'=>'file', 'multiple'=>1, 'accept'=>'.jpg,.jpeg,.png,.gif,.webp,.avif', 'help'=>$fileUploadHelp, 'queue'=>1, 'upload_token'=>$D.R.FileListUploadToken]}
			</div>
			<div class="col-md-auto">
				{capture assign="fileUploadLabel"}{i18n key="file_upload_button"}{/capture}
				{input p=['type'=>'submit', 'label'=>$fileUploadLabel, 'class'=>'btn-primary']}
			</div>
		</div>
	</div>
</form>
	<form method="post" id="file-list-form">
		<input type="hidden" name="D[ACTION]" value='save'>
		<input type="hidden" name="R[activeModuleId]" value=''>

		<div class="tab-content">
		{foreach from=$D.R.FileModules item="kMOD"}
			{$MOD = $D.MODULE.D[$kMOD]}
			<div class="tab-pane fade " id="{$kMOD}">
		<table class="table">
			<thead>
				<tr>
				<th scope="col">{i18n key="file_id"}</th>
				<th scope="col">{i18n key="file_image"}</th>
				<th scope="col">{i18n key="file_active"}</th>
				<th scope="col">{i18n key="file_url"}</th>
				<th scope="col">{i18n key="file_size"}</th>
				<th scope="col">{i18n key="file_extension"}</th>
				<th scope="col"></th>
				</tr>
			</thead>
			<tbody>
			{foreach from=$MOD.FILE.D key="kFIL" item="FIL"}
				<tr>
					<td scope="row">{$kFIL}</td>
					<td scope="row"><img src="./file/{$kFIL}_25x25.{$FIL.Extension}"></td>
					<td scope="row">{input p=['name' => "D[FILE][D][{$kFIL}][Active]", "type" => 'checkbox', 'value'=>$FIL.Active]}</td>
					<td scope="row"><a href="./file/{$kFIL}_100x100.{$FIL.Extension}" target="_blank">/file/{$kFIL}_100x100.{$FIL.Extension}</a></td>
					<td>{$FIL.Size} byte</td>
					<td>{$FIL.Extension}</td>
					<td class="text-end">
						<input type="hidden" class="file-delete-id" name="R[delete][{$kMOD}][]" value="{$kFIL}" disabled>
						<button type="button" class="btn btn-outline-danger btn-sm file-delete" title="{i18n key='file_delete'}" aria-label="{i18n key='file_delete'}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
					</td>
				</tr>
			{/foreach}
			</tbody>
		</table>
			</div>
			{/foreach}
		</div>
	</form>
	<script>
		{literal}
		// Delete-Button: Zeile ausblenden und zum Löschen markieren, entfernt wird erst beim Speichern
		$('.file-delete').on('click', function() {
			var row = $(this).closest('tr');
			row.find('.file-delete-id').prop('disabled', false);
			row.addClass('d-none');
		});
		{/literal}
	</script>
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex flex-wrap gap-2">
		<button type="submit" form="file-list-form" class="btn btn-primary btn-sm">{i18n key="file_save"}</button>
	</div>
{/block}