{block name="inner_body"}
	{if $D.R.BackupError|default:''}
		<div class="alert alert-danger m-2" role="alert">{$D.R.BackupError|escape}</div>
	{/if}
	{if $D.R.BackupResult|default:null}
		<div class="alert {if $D.R.BackupResult.success}alert-success{else}alert-danger{/if} m-2" role="status">{$D.R.BackupResult.message|escape}</div>
	{/if}
	{foreach from=$D.R.BackupModules key="moduleId" item="module"}
		<section class="p-3 border-bottom">
			<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
				<h2 class="h5 text-break">{$moduleId|escape}{if !$module.active} <small class="text-body-secondary">{i18n key="backup_inactive"}</small>{/if}</h2>
				<form method="post">
					<input type="hidden" name="R[ACTION]" value="create">
					<input type="hidden" name="R[BackupModule]" value="{$moduleId|escape}">
					<button type="submit" class="btn btn-primary btn-sm" {if !$module.hasDatabase}disabled{/if}>{i18n key="backup_create"}</button>
				</form>
			</div>
			<p class="text-body-secondary mb-2">{i18n key="backup_expected_version"}:
				{if $module.expectedDatabaseVersion !== null}{$module.expectedDatabaseVersion|escape}{else}{i18n key="backup_version_unknown"}{/if}
			</p>
			{if $module.metadataError|default:''}<div class="alert alert-danger" role="alert">{$module.metadataError|escape}</div>{/if}
			<div class="table-responsive">
				<table class="table table-hover align-middle">
					<thead><tr><th>{i18n key="backup_date"}</th><th>{i18n key="backup_module_version"}</th><th>{i18n key="backup_db_version"}</th><th>{i18n key="backup_size"}</th><th>{i18n key="backup_actions"}</th></tr></thead>
					<tbody>
					{foreach from=$module.backups item="item"}
						<tr>
							<td>{$item.date|escape}</td>
							<td>{$item.version|escape}</td>
							<td>{$item.databaseVersion|escape}
								{if $module.expectedDatabaseVersion !== null && $item.databaseVersion != $module.expectedDatabaseVersion}
									<i class="fa-solid fa-triangle-exclamation text-warning" role="img" title="{i18n key='backup_version_warning'}" aria-label="{i18n key='backup_version_warning'}"></i>
								{/if}
							</td>
							<td>{$item.size|escape} bytes</td>
							<td>
								<div class="d-flex flex-wrap gap-1">
									<form method="post">
										<input type="hidden" name="R[ACTION]" value="download">
										<input type="hidden" name="R[BackupModule]" value="{$moduleId|escape}">
										<input type="hidden" name="R[BackupName]" value="{$item.name|escape}">
										<button type="submit" class="btn btn-outline-primary btn-sm" title="{i18n key='backup_download'}" aria-label="{i18n key='backup_download'}"><i class="fa-solid fa-download" aria-hidden="true"></i></button>
									</form>
									<form method="post" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{i18n key='backup_delete_confirm'}">
										<input type="hidden" name="R[ACTION]" value="delete">
										<input type="hidden" name="R[BackupModule]" value="{$moduleId|escape}">
										<input type="hidden" name="R[BackupName]" value="{$item.name|escape}">
										<button type="submit" class="btn btn-outline-danger btn-sm" title="{i18n key='backup_delete'}" aria-label="{i18n key='backup_delete'}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
									</form>
									{if ($module.type|default:'') !== 'core' && $module.expectedDatabaseVersion !== null && $item.databaseVersion <= $module.expectedDatabaseVersion && $module.hasDatabase}
										<form method="post" onsubmit="if (!confirm(this.dataset.confirm)) return false; this.querySelector('button').disabled = true; this.querySelector('.restore-wait').hidden = false;" data-confirm="{i18n key='backup_restore_confirm'}">
											<input type="hidden" name="R[ACTION]" value="restore">
											<input type="hidden" name="R[Page]" value="admin__module.backup">
											<input type="hidden" name="R[ModuleId]" value="fremeo/core">
											<input type="hidden" name="R[BackupModule]" value="{$moduleId|escape}">
											<input type="hidden" name="R[BackupName]" value="{$item.name|escape}">
											<label>{i18n key="backup_before_restore"}
												<select name="R[BackupBeforeRestore]" required>
													<option value="">{i18n key="backup_choose"}</option>
													<option value="yes">{i18n key="backup_yes"}</option>
													<option value="no">{i18n key="backup_no"}</option>
												</select>
											</label>
											<button type="submit" class="btn btn-outline-secondary btn-sm" title="{i18n key='backup_restore'}" aria-label="{i18n key='backup_restore'}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
											<span class="restore-wait" hidden role="status">{i18n key="backup_restore_wait"}</span>
										</form>
									{else}
										<button type="button" class="btn btn-outline-secondary btn-sm" disabled title="{i18n key='backup_restore_unavailable'}" aria-label="{i18n key='backup_restore'}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
									{/if}
								</div>
							</td>
						</tr>
					{foreachelse}
						<tr><td colspan="5" class="text-body-secondary">{i18n key="backup_empty"}</td></tr>
					{/foreach}
					</tbody>
				</table>
			</div>
		</section>
	{/foreach}
{/block}
