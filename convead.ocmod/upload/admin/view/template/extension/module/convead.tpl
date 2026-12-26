<?php echo $header; ?><?php echo $column_left; ?>

<div id="content">

	<div class="page-header">
		<div class="container-fluid">
			<div class="pull-right">
				<button type="submit" form="form-convead" data-toggle="tooltip" title="<?php echo $button_save; ?>" class="btn btn-primary"><i class="fa fa-save"></i></button>
			<a href="<?php echo $cancel; ?>" data-toggle="tooltip" title="<?php echo $button_cancel; ?>" class="btn btn-default"><i class="fa fa-reply"></i></a></div>
			<h1><?php echo $heading_title; ?></h1>
			<ul class="breadcrumb">
				<?php foreach ($breadcrumbs as $breadcrumb): ?>
					<li><a href="<?php echo $breadcrumb['href']; ?>"><?php echo $breadcrumb['text']; ?></a></li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>

	<div class="container-fluid">
		<?php if (!function_exists('curl_exec')): ?>
			<div class="alert alert-warning">
				<i class="fa fa-check-circle"></i>
				<?php echo $curl_disable; ?>
			</div>
		<?php endif; ?>
		<?php if ($error_warning): ?>
			<div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> <?php echo $error_warning; ?>
				<button type="button" class="close" data-dismiss="alert">&times;</button>
			</div>
		<?php endif; ?>
		<?php if ($diag): ?>
        <div class="panel panel-default">
          <div class="panel-heading"><strong><?php echo $diag_title; ?></strong></div>
          <div class="panel-body">
            <p><?php echo htmlspecialchars($diag['checked'].' · '.$diag['result'], ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="help-block"><?php echo $diag_hint; ?></p>
            <?php if ($diag['errors']): ?>
            <strong><?php echo $diag_errors; ?></strong>
            <table class="table table-striped"><tbody>
            <?php foreach ($diag['errors'] as $err): ?>
              <tr><td>#<?php echo (int)$err['order_id']; ?></td><td><?php echo htmlspecialchars($err['last_error'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?php echo (int)$err['attempts']; ?></td><td><?php echo htmlspecialchars($err['due'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>
        <div class="panel panel-default">
			<div class="panel-heading">
				<h3 class="panel-title"><i class="fa fa-pencil"></i> <?php echo $text_edit; ?></h3>
			</div>
			<div class="panel-body">
				<form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data" id="form-convead" class="form-horizontal">
					<div class="form-group">
						<label class="col-sm-2 control-label" for="input-status"><?php echo $entry_status; ?></label>
						<div class="col-sm-10">
							<select name="convead_status" id="input-status" class="form-control">
								<?php if ($convead_status): ?>
									<option value="1" selected="selected"><?php echo $text_enabled; ?></option>
									<option value="0"><?php echo $text_disabled; ?></option>
									<?php else: ?>
									<option value="1"><?php echo $text_enabled; ?></option>
									<option value="0" selected="selected"><?php echo $text_disabled; ?></option>
								<?php endif; ?>
							</select>
						</div>			
					</div>
					<div class="form-group">
						<label class="col-sm-2 control-label" for="input-appkey"><?php echo $entry_app_key; ?></label>
						<div class="col-sm-10">
							<input name="convead_app_key" id="input-appkey" class="form-control" type="text" value="<?php echo htmlspecialchars((string)$convead_app_key, ENT_QUOTES, 'UTF-8');?>">                
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-2 control-label" for="input-statuses"><?php echo $entry_statuses; ?></label>
						<div class="col-sm-10">
							<input class="form-control" name="convead_purchase_statuses" id="input-statuses" value="<?php echo htmlspecialchars((string)$statuses, ENT_QUOTES, 'UTF-8'); ?>">
							<p class="help-block"><?php echo $help_statuses; ?></p>
						</div>
					</div>
				</form>
			</div>
		</div>
	</div>

</div>

<?php echo $footer; ?>