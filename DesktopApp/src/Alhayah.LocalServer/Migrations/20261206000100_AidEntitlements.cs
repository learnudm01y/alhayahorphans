using Alhayah.LocalServer.Data;
using Microsoft.EntityFrameworkCore.Infrastructure;
using Microsoft.EntityFrameworkCore.Migrations;

#nullable disable

namespace Alhayah.LocalServer.Migrations;

[DbContext(typeof(LocalDbContext))]
[Migration("20261206000100_AidEntitlements")]
public sealed class AidEntitlements : Migration
{
    protected override void Up(MigrationBuilder migrationBuilder)
    {
        migrationBuilder.CreateTable(
            name: "aid_entitlements",
            columns: table => new
            {
                id = table.Column<Guid>(type: "TEXT", nullable: false),
                family_file_id_number = table.Column<ulong>(type: "TEXT", nullable: false),
                family_member_client_uuid = table.Column<Guid>(type: "TEXT", nullable: true),
                beneficiary_identity_number_snapshot = table.Column<string>(type: "TEXT", maxLength: 100, nullable: false),
                beneficiary_full_name_snapshot = table.Column<string>(type: "TEXT", maxLength: 400, nullable: false),
                aid_cycle_id = table.Column<Guid>(type: "TEXT", nullable: false),
                aid_category_id = table.Column<Guid>(type: "TEXT", nullable: false),
                aid_item_id = table.Column<Guid>(type: "TEXT", nullable: true),
                donor_organization_id = table.Column<Guid>(type: "TEXT", nullable: false),
                supplier_id = table.Column<Guid>(type: "TEXT", nullable: true),
                sponsorship_client_uuid = table.Column<Guid>(type: "TEXT", nullable: true),
                amount = table.Column<decimal>(type: "TEXT", nullable: true),
                quantity = table.Column<decimal>(type: "TEXT", nullable: true),
                currency_code = table.Column<string>(type: "TEXT", maxLength: 3, nullable: true),
                status = table.Column<string>(type: "TEXT", maxLength: 50, nullable: false),
                eligible_at = table.Column<DateTimeOffset>(type: "TEXT", nullable: false),
                notes = table.Column<string>(type: "TEXT", nullable: true),
                concurrency_token = table.Column<Guid>(type: "TEXT", nullable: false),
                row_version = table.Column<long>(type: "INTEGER", nullable: false),
                created_at = table.Column<DateTimeOffset>(type: "TEXT", nullable: false),
                updated_at = table.Column<DateTimeOffset>(type: "TEXT", nullable: false),
                deleted_at = table.Column<DateTimeOffset>(type: "TEXT", nullable: true),
                last_modified_by_device_id = table.Column<string>(type: "TEXT", maxLength: 64, nullable: false),
                deleted_by_device_id = table.Column<string>(type: "TEXT", maxLength: 64, nullable: true)
            },
            constraints: table => table.PrimaryKey("PK_aid_entitlements", item => item.id));

        migrationBuilder.CreateIndex(
            name: "IX_aid_entitlements_family_file_id_number_family_member_client_uuid_aid_cycle_id_aid_category_id",
            table: "aid_entitlements",
            columns: new[] { "family_file_id_number", "family_member_client_uuid", "aid_cycle_id", "aid_category_id" },
            unique: true);

        migrationBuilder.CreateIndex(
            name: "IX_aid_entitlements_sponsorship_client_uuid",
            table: "aid_entitlements",
            column: "sponsorship_client_uuid");
    }

    protected override void Down(MigrationBuilder migrationBuilder)
    {
        migrationBuilder.DropTable(name: "aid_entitlements");
    }
}
