{block name="inner_body"}
	{if $D.R.LogDateInvalid|default:false}
		<div class="alert alert-danger m-2" role="alert">{i18n key="log_invalid_date"}</div>
	{/if}
	<div class="table-responsive">
		<table class="table table-hover align-middle">
			<thead>
				<tr>
					<th scope="col">{i18n key="log_timestamp"}</th>
					<th scope="col">{i18n key="log_module"}</th>
					<th scope="col">{i18n key="log_level"}</th>
					<th scope="col">{i18n key="log_message"}</th>
				</tr>
			</thead>
			<tbody>
				{foreach from=$D.LOG.D|default:[] item="log"}
					<tr>
						<td>{if isset($log.Timestamp)}{date('d.m.Y H:i:s', (int)$log.Timestamp)|escape}{/if}</td>
						<td>{$log.ModuleId|default:''|escape}</td>
						<td>{$log.Level|default:''|escape}</td>
						<td class="text-break">{$log.Message|default:''|escape}</td>
					</tr>
				{foreachelse}
					<tr><td colspan="4" class="text-body-secondary">{i18n key="log_empty"}</td></tr>
				{/foreach}
			</tbody>
		</table>
	</div>
{/block}

{block name="inner_footer"}
	<div class="bg-body-tertiary border-top p-2 d-flex flex-wrap gap-2 align-items-end">
		<form method="post" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{i18n key='log_delete_all_confirm'}">
			<input type="hidden" name="R[ACTION]" value="delete_all">
			<button type="submit" class="btn btn-outline-danger btn-sm">{i18n key="log_delete_all"}</button>
		</form>
		<form method="post" class="d-flex flex-wrap gap-2 align-items-end" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{i18n key='log_delete_before_confirm'}">
			<input type="hidden" name="R[ACTION]" value="delete_before">
			<div>
				<label for="log-before" class="form-label">{i18n key="log_before_date"}</label>
				<input id="log-before" type="date" name="R[BeforeDate]" class="form-control form-control-sm" required>
			</div>
			<button type="submit" class="btn btn-outline-danger btn-sm">{i18n key="log_delete_before"}</button>
		</form>
	</div>
{/block}
