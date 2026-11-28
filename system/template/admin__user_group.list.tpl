{block name="inner_body"}
	<form method="post" id="group-list-form">
		<input type="hidden" name="R[ACTION]" value="save">
		<div class="p-2">
			<a href="?R[Page]=admin__user_group.edit&amp;R[ModuleId]=fremeo/core&amp;R[ACTION]=new" class="btn btn-primary btn-sm">{i18n key="group_new"}</a>
		</div>
		<div class="table-responsive">
			<table class="table table-hover align-middle">
				<thead><tr>
					<th scope="col">{i18n key="user_id"}</th>
					<th scope="col">{i18n key="user_active"}</th>
					<th scope="col">{i18n key="user_name"}</th>
					<th scope="col">{i18n key="group_rights"}</th>
					<th scope="col"></th>
				</tr></thead>
				<tbody>
					{foreach from=$D.USER_GROUP.D|default:[] key="kUG" item="UG"}
						<tr>
							<th scope="row"><a href="?R[Page]=admin__user_group.edit&amp;R[ModuleId]=fremeo/core&amp;R[Id]={$kUG|escape:'url'}">{$kUG|escape}</a></th>
							<td>{input p=['name' => "D[USER_GROUP][D][{$kUG}][Active]", 'type' => 'checkbox', 'value' => $UG.Active|default:0]}</td>
							<td>{$UG.Name|default:''|escape}</td>
							<td>{foreach from=$UG.PAGE.D|default:[] key="kPage" item="page"}{if $page.Active|default:0}<span class="badge text-bg-secondary">{$kPage|escape}</span> {/if}{/foreach}</td>
							<td class="text-end">
								{if !($UG.Undeletable|default:0)}
									<input type="hidden" name="R[DeleteGroup][]" value="{$kUG|escape}" disabled>
									<button type="button" class="btn btn-outline-danger btn-sm group-delete" data-confirm="{i18n key='group_delete_confirm'}" aria-label="{i18n key='group_delete'}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
								{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		</div>
	</form>
	<script>
		document.querySelectorAll('.group-delete').forEach(function (button) {
			button.addEventListener('click', function () {
				if (!confirm(button.dataset.confirm)) return;
				const row = button.closest('tr');
				row.querySelector('input[name="R[DeleteGroup][]"]').disabled = false;
				row.classList.add('d-none');
			});
		});
	</script>
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
		<div class="d-flex gap-2">
			<button type="submit" form="group-list-form" class="btn btn-primary btn-sm">{i18n key="user_save"}</button>
			<a class="btn btn-outline-secondary btn-sm" href="?R[Page]=admin__user_group.list&amp;R[ModuleId]=fremeo/core">{i18n key="user_cancel"}</a>
		</div>
		<div class="text-body-secondary">{i18n key="user_count" values=['count' => $D.USER_GROUP.COUNT|default:0]}</div>
	</div>
{/block}
