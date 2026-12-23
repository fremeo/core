{block name="inner_body"}
	<form method="get" class="p-2 border-bottom" id="link-search-form">
		<input type="hidden" name="R[Page]" value="admin__link.list">
		<input type="hidden" name="R[ModuleId]" value="fremeo/core">
		<label for="link-search" class="form-label">{i18n key="link_search_label"}</label>
		<div class="input-group">
			<input type="search" id="link-search" name="R[LinkSearch]" class="form-control" value="{$D.R.LinkSearch|default:''|escape}" aria-describedby="link-search-help">
			<button type="submit" class="btn btn-outline-primary">{i18n key="link_search_button"}</button>
		</div>
		<div id="link-search-help" class="form-text">{i18n key="link_search_help"}</div>
	</form>
	<form method="post" id="link-list-form">
		<input type="hidden" name="R[ACTION]" value="save">
		<input type="hidden" name="R[LinkSearch]" value="{$D.R.LinkSearch|default:''|escape}">
		<div class="sticky-top bg-body border-bottom" style="z-index: 1000;">
			<ul class="nav nav-tabs">
				{foreach from=$D.R.LinkModules item="kMOD" name="linkTabs"}
					{$MOD = $D.MODULE.D[$kMOD]}
					<li class="nav-item">
						<a class="nav-link position-relative{if $smarty.foreach.linkTabs.first} active{/if}" href="#links-{md5($kMOD)}" data-bs-toggle="tab" role="tab" aria-controls="links-{md5($kMOD)}" aria-selected="{if $smarty.foreach.linkTabs.first}true{else}false{/if}">{$kMOD|escape}
							{if $D.R.LinkCounts[$kMOD] > 0 || ($D.R.LinkSearch|default:'') !== ''}
								<span class="badge rounded-pill bg-danger">
									{$D.R.LinkCounts[$kMOD]}
								</span>
							{/if}
						</a>
					</li>
						
				{/foreach}
			</ul>
		</div>
		<div class="tab-content">
			{foreach from=$D.R.LinkModules item="kMOD" name="linkPanels"}
				{$MOD = $D.MODULE.D[$kMOD]}
				<div class="tab-pane fade{if $smarty.foreach.linkPanels.first} show active{/if}" id="links-{md5($kMOD)}" role="tabpanel">
					<div class="table-responsive">
					<table class="table table-hover align-middle">
						<thead class="table-group-divider">
							<tr>
								<th scope="col"><input type="checkbox" class="form-check-input check-all-delete" aria-label="{i18n key="link_select_all"}"></th>
								<th scope="col">{i18n key="link_id"}</th>
								<th scope="col">{i18n key="link_active"}</th>
								{*<th scope="col">ModuleId</th>*}
								<th scope="col">{i18n key="link_from_url"}</th>
								<th scope="col">{i18n key="link_to_url"}</th>
								<th scope="col"></th>
							</tr>
						</thead>
						<tbody>


							{foreach from=$MOD.LINK.D|default:[] key="kLIN" item="LIN"}
								<tr>
									<td> <input type="checkbox" name="R[delete][{$kMOD|escape}][]" value="{$kLIN|escape}" class="form-check-input deleteBox" aria-label="{i18n key="link_select_delete"}"> </td>
									<th scope="row">{$kLIN|escape}</th>
									<th scope="row">{input p=['name' => "D[MODULE][D][{$kMOD}][LINK][D][{$kLIN}][Active]", 'type' =>
										'checkbox', 'value'=>$LIN.Active]}</th>
									{*<th scope="row">{$LIN.ModuleId}</th>*}
									<td>{if 1 || $LIN.ModuleId}{$LIN.FromURL|escape}
										{else}
											{input p=['name'=>"D[MODULE][D][{$kMOD}][LINK][D][{$kLIN}][FromURL]",
										'value'=>$LIN.FromURL ]}{/if}</td>
									<td>{if 1 || $LIN.ModuleId}{$LIN.ToURL|escape}
										{else}
											{input p=['name' => "D[MODULE][D][{$kMOD}][LINK][D][{$kLIN}][ToURL]",
										'value'=>$LIN.ToURL]}{/if}</td>
									<td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm link-delete" title="{i18n key="link_delete"}" aria-label="{i18n key="link_delete"}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></td>
								</tr>
							{foreachelse}
								<tr><td colspan="6" class="text-body-secondary">{i18n key="link_empty"}</td></tr>
							{/foreach}
						</tbody>
					</table>
					</div>
				</div>
			{/foreach}
		</div>
	</form>
	<div id="link-list-labels" hidden data-delete-confirm="{i18n key="link_delete_confirm"}"></div>
	<script>
		$('.check-all-delete').on('change', function() {
			$(this).closest('table').find('.deleteBox').prop('checked', this.checked);
		});

		// Delete-Button: Zeile ausblenden und zum Löschen markieren, entfernt wird erst beim Speichern
		$('.link-delete').on('click', function() {
			if (!confirm(document.getElementById('link-list-labels').dataset.deleteConfirm)) return;
			var row = $(this).closest('tr');
			row.find('.deleteBox').prop('checked', true);
			row.addClass('d-none');
		});
	</script>

{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
		<div class="d-flex gap-2">
			<button type="submit" form="link-list-form" class="btn btn-primary btn-sm">{i18n key="link_save"}</button>
			<a class="btn btn-outline-secondary btn-sm" href="?R[Page]=admin__link.list&amp;R[ModuleId]=fremeo/core">{i18n key="link_cancel"}</a>
		</div>
		<div class="text-body-secondary">
			{$linkCount = 0}
			{foreach $D.R.LinkModules as $linkModule}{$linkCount = $linkCount + ($D.R.LinkCounts[$linkModule]|default:0)}{/foreach}
			{i18n key="link_count" values=['count' => $linkCount]}
		</div>
	</div>
{/block}