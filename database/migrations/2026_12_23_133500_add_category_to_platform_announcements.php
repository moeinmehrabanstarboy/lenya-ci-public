<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('platform_announcements',function(Blueprint $table):void{$table->string('category',32)->default('product');$table->index(['category','created_at'],'platform_announcements_category_created_idx');});}
 public function down():void {Schema::table('platform_announcements',function(Blueprint $table):void{$table->dropIndex('platform_announcements_category_created_idx');$table->dropColumn('category');});}
};
