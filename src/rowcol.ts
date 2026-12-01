/** A hex position in doubled coordinates (see RowCol.php): Home is at row 50, column 50. */
export class RowCol {
    public constructor(public readonly row: number, public readonly col: number) {}

    /**
     * Splits a packed rowcol (100 * row + col) into its row and column.
     * Works for negative rows and columns, as long as the column stays within -49..49.
     */
    public static unpack(rowcol: number): RowCol {
        return new RowCol(Math.trunc(rowcol / 100), Math.trunc(rowcol % 100));
    }

    /** The packed form the server uses, the inverse of unpack. */
    public pack(): number {
        return this.row * 100 + this.col;
    }
}
